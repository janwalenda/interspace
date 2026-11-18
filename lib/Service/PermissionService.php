<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\AdminAssignment;
use OCA\Interspace\Db\AdminAssignmentMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\PermissionMapper;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\InputReader;
use OCP\AppFramework\Db\TTransactional;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;

/**
 * Central authorization for Interspace, based on Nextcloud users and groups.
 *
 * - App administrators are Nextcloud administrators and members of groups assigned to the app scope.
 * - Schedule administrators administer a schedule and its resources; resource administrators one resource.
 *   App administrators are implicitly administrators of everything.
 * - A resource without permission entries can be booked by every signed-in user. Once entries exist,
 *   only the listed users and groups have access, with level "view" or "book".
 * - Hidden resources are only visible to their administrators.
 */
final class PermissionService {
	use TTransactional;

	public const CODE_UNKNOWN_GROUP = 'unknown_group';
	public const NEXTCLOUD_ADMIN_GROUP = 'admin';

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly AdminAssignmentMapper $admins,
		private readonly PermissionMapper $permissions,
		private readonly IGroupManager $groupManager,
		private readonly IDBConnection $db,
	) {
	}

	public function isAppAdmin(IUser $user): bool {
		return $this->groupManager->isAdmin($user->getUID())
			|| $this->hasAssignment($user, static fn (AdminAssignment $a): bool => $a->getAdminScope() === AdminScope::App);
	}

	public function isScheduleAdmin(IUser $user, int $scheduleId): bool {
		return $this->isAppAdmin($user)
			|| $this->hasAssignment($user, static fn (AdminAssignment $a): bool => $a->getAdminScope() === AdminScope::Schedule && $a->getScopeId() === $scheduleId);
	}

	public function isResourceAdmin(IUser $user, BookableResource $resource): bool {
		return $this->isScheduleAdmin($user, $resource->getScheduleId())
			|| $this->hasAssignment($user, static fn (AdminAssignment $a): bool => $a->getAdminScope() === AdminScope::Resource && $a->getScopeId() === $resource->getId());
	}

	/**
	 * Users who administer the resource through resource, schedule or app administrator groups.
	 * Falls back to Nextcloud administrators when no administrator groups are assigned.
	 *
	 * @return list<IUser> unique users
	 */
	public function adminUsersOf(BookableResource $resource): array {
		$groupIds = [];
		foreach ([
			[AdminScope::Resource, $resource->getId()],
			[AdminScope::Schedule, $resource->getScheduleId()],
			[AdminScope::App, null],
		] as [$scope, $scopeId]) {
			foreach ($this->admins->findByScope($scope, $scopeId) as $assignment) {
				$groupIds[] = $assignment->getGroupId();
			}
		}
		if ($groupIds === []) {
			$groupIds = [self::NEXTCLOUD_ADMIN_GROUP];
		}
		$users = [];
		foreach (array_unique($groupIds) as $groupId) {
			foreach ($this->groupManager->get($groupId)?->getUsers() ?? [] as $user) {
				$users[$user->getUID()] = $user;
			}
		}
		return array_values($users);
	}

	/**
	 * Effective access of a user to a resource, or null for no access.
	 */
	public function accessLevel(IUser $user, BookableResource $resource): ?PermissionLevel {
		if ($this->isResourceAdmin($user, $resource)) {
			return PermissionLevel::Book;
		}
		if ($resource->getResourceStatus() === ResourceStatus::Hidden) {
			return null;
		}
		if ($this->permissions->findByResource($resource->getId()) === []) {
			return PermissionLevel::Book;
		}
		$best = null;
		foreach ($this->permissions->findForUser($user->getUID(), $this->groupIds($user), $resource->getId()) as $permission) {
			$level = $permission->getPermissionLevel();
			if ($best === null || $level->includes($best)) {
				$best = $level;
			}
		}
		return $best;
	}

	public function canView(IUser $user, BookableResource $resource): bool {
		return $this->accessLevel($user, $resource)?->includes(PermissionLevel::View) ?? false;
	}

	public function canBook(IUser $user, BookableResource $resource): bool {
		return $this->accessLevel($user, $resource)?->includes(PermissionLevel::Book) ?? false;
	}

	/**
	 * @throws ForbiddenException if the user is not an app administrator
	 */
	public function requireAppAdmin(IUser $user): void {
		if (!$this->isAppAdmin($user)) {
			throw new ForbiddenException('Only Interspace administrators may do this');
		}
	}

	/**
	 * @throws ForbiddenException if the user is not an administrator of the schedule
	 */
	public function requireScheduleAdmin(IUser $user, int $scheduleId): void {
		if (!$this->isScheduleAdmin($user, $scheduleId)) {
			throw new ForbiddenException('Only administrators of this schedule may do this');
		}
	}

	/**
	 * @throws ForbiddenException if the user is not an administrator of the resource
	 */
	public function requireResourceAdmin(IUser $user, BookableResource $resource): void {
		if (!$this->isResourceAdmin($user, $resource)) {
			throw new ForbiddenException('Only administrators of this resource may do this');
		}
	}

	/**
	 * @return list<AdminAssignment>
	 */
	public function adminAssignments(AdminScope $scope, ?int $scopeId = null): array {
		return $this->admins->findByScope($scope, $scope->needsScopeId() ? $scopeId : null);
	}

	/**
	 * Replace the administrator groups of a scope.
	 *
	 * @param list<string> $groupIds
	 * @return list<AdminAssignment>
	 * @throws ValidationException for unknown groups or a missing scope id
	 */
	public function setAdminGroups(AdminScope $scope, ?int $scopeId, array $groupIds): array {
		$input = new InputReader([]);
		if ($scope->needsScopeId() && $scopeId === null) {
			$input->error('scopeId', InputReader::CODE_REQUIRED, 'A schedule or resource id is required for this scope');
		}
		$groupIds = array_values(array_unique($groupIds));
		foreach ($groupIds as $index => $groupId) {
			if (!$this->groupManager->groupExists($groupId)) {
				$input->error("groups.{$index}", self::CODE_UNKNOWN_GROUP, "Unknown group \"{$groupId}\"");
			}
		}
		$input->throwIfInvalid();
		$scopeId = $scope->needsScopeId() ? $scopeId : null;

		return $this->atomic(function () use ($scope, $scopeId, $groupIds): array {
			foreach ($this->admins->findByScope($scope, $scopeId) as $existing) {
				$this->admins->delete($existing);
			}
			$assignments = [];
			foreach ($groupIds as $groupId) {
				$assignment = new AdminAssignment();
				$assignment->setAdminScope($scope);
				$assignment->setScopeId($scopeId);
				$assignment->setGroupId($groupId);
				$assignments[] = $this->admins->insert($assignment);
			}
			return $assignments;
		}, $this->db);
	}

	/**
	 * @param callable(AdminAssignment): bool $matches
	 */
	private function hasAssignment(IUser $user, callable $matches): bool {
		foreach ($this->admins->findByGroups($this->groupIds($user)) as $assignment) {
			if ($matches($assignment)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return list<string>
	 */
	private function groupIds(IUser $user): array {
		return $this->groupManager->getUserGroupIds($user);
	}
}
