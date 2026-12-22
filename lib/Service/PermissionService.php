<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\AdminAssignment;
use OCA\Interspace\Db\AdminAssignmentMapper;
use OCA\Interspace\Db\AreaMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\PermissionMapper;
use OCA\Interspace\Db\ScheduleMapper;
use OCA\Interspace\Domain\Access\AdminGrants;
use OCA\Interspace\Domain\Area\AreaTree;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\InputReader;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\TTransactional;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Central authorization for Interspace, based on Nextcloud users and groups.
 *
 * - Administrators are Nextcloud users or groups assigned to a scope: the app, an area, a schedule
 *   or a resource. Rights are inherited downwards: app → area → sub-areas → schedule → resource.
 *   Nextcloud administrators are always app administrators.
 * - A resource without permission entries can be booked by every signed-in user. Once entries exist,
 *   only the listed users and groups have access, with level "view" or "book".
 * - Hidden resources are only visible to their administrators.
 *
 * The area tree, the areas of schedules and each user's assignments are loaded once per request;
 * changes made through this service or AreaService reset that cache.
 */
final class PermissionService {
	use TTransactional;

	public const CODE_UNKNOWN_GROUP = 'unknown_group';
	public const CODE_UNKNOWN_USER = 'unknown_user';
	public const NEXTCLOUD_ADMIN_GROUP = 'admin';

	private ?AreaTree $tree = null;
	/** @var array<int, ?int>|null schedule id => area id */
	private ?array $scheduleAreas = null;
	/** @var array<string, AdminGrants> user id => grants */
	private array $grants = [];

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly AdminAssignmentMapper $admins,
		private readonly AreaMapper $areas,
		private readonly ScheduleMapper $schedules,
		private readonly BookableResourceMapper $resources,
		private readonly PermissionMapper $permissions,
		private readonly IGroupManager $groupManager,
		private readonly IUserManager $userManager,
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}

	public function isAppAdmin(IUser $user): bool {
		return $this->grants($user)->app;
	}

	public function isAreaAdmin(IUser $user, int $areaId): bool {
		return $this->grants($user)->isAreaAdmin($areaId);
	}

	public function isScheduleAdmin(IUser $user, int $scheduleId): bool {
		return $this->grants($user)->isScheduleAdmin($scheduleId, $this->areaOfSchedule($scheduleId));
	}

	public function isResourceAdmin(IUser $user, BookableResource $resource): bool {
		return $this->grants($user)->isResourceAdmin($resource->getId(), $resource->getScheduleId(), $this->areaOfSchedule($resource->getScheduleId()));
	}

	/**
	 * Whether the user may create, move and delete things directly in an area. Outside any area
	 * (null) only app administrators may.
	 */
	public function maySetUpIn(IUser $user, ?int $areaId): bool {
		return $areaId === null ? $this->isAppAdmin($user) : $this->isAreaAdmin($user, $areaId);
	}

	/**
	 * Whether the user administers a scope, directly or through one of its parents. Administrators
	 * of a scope may also change who administers it.
	 */
	public function isScopeAdmin(IUser $user, AdminScope $scope, ?int $scopeId): bool {
		if ($scope === AdminScope::App || $scopeId === null) {
			return $this->isAppAdmin($user);
		}
		return match ($scope) {
			AdminScope::Area => $this->isAreaAdmin($user, $scopeId),
			AdminScope::Schedule => $this->isScheduleAdmin($user, $scopeId),
			AdminScope::Resource => $this->resourceAdmin($user, $scopeId),
		};
	}

	/**
	 * What the user administers, with inheritance.
	 */
	public function grants(IUser $user): AdminGrants {
		$userId = $user->getUID();
		if (!isset($this->grants[$userId])) {
			$app = $this->groupManager->isAdmin($userId);
			$byScope = [AdminScope::Area->value => [], AdminScope::Schedule->value => [], AdminScope::Resource->value => []];
			foreach ($this->admins->findForUser($userId, $this->groupIds($user)) as $assignment) {
				$scopeId = $assignment->getScopeId();
				if ($assignment->getAdminScope() === AdminScope::App) {
					$app = true;
				} elseif ($scopeId !== null) {
					$byScope[$assignment->getScope()][] = $scopeId;
				}
			}
			$this->grants[$userId] = new AdminGrants(
				$app,
				$this->areaTree(),
				$byScope[AdminScope::Area->value],
				$byScope[AdminScope::Schedule->value],
				$byScope[AdminScope::Resource->value],
			);
		}
		return $this->grants[$userId];
	}

	/**
	 * Schedules the user administers, directly or through an area or the app.
	 *
	 * @return list<int>
	 */
	public function administeredScheduleIds(IUser $user): array {
		$grants = $this->grants($user);
		$this->scheduleAreas ??= $this->schedules->areaIds();
		$ids = [];
		foreach ($this->scheduleAreas as $scheduleId => $areaId) {
			if ($grants->isScheduleAdmin($scheduleId, $areaId)) {
				$ids[] = $scheduleId;
			}
		}
		return $ids;
	}

	public function areaTree(): AreaTree {
		if ($this->tree === null) {
			$parents = [];
			foreach ($this->areas->findAll() as $area) {
				$parents[$area->getId()] = $area->getParentId();
			}
			$this->tree = new AreaTree($parents);
		}
		return $this->tree;
	}

	/**
	 * @return int|null area of the schedule, null for none or an unknown schedule
	 */
	public function areaOfSchedule(int $scheduleId): ?int {
		if ($this->scheduleAreas === null || !array_key_exists($scheduleId, $this->scheduleAreas)) {
			// Reload for schedules created after the cache was filled.
			$this->scheduleAreas = $this->schedules->areaIds();
		}
		return $this->scheduleAreas[$scheduleId] ?? null;
	}

	/**
	 * Drop the cached area tree, schedule areas and assignments after they changed.
	 */
	public function forget(): void {
		$this->tree = null;
		$this->scheduleAreas = null;
		$this->grants = [];
	}

	/**
	 * Users who administer the resource through the resource, its schedule, the schedule's areas or
	 * the app. Falls back to Nextcloud administrators when nobody is assigned.
	 *
	 * @return list<IUser> unique users
	 */
	public function adminUsersOf(BookableResource $resource): array {
		$scopes = [[AdminScope::Resource, $resource->getId()], [AdminScope::Schedule, $resource->getScheduleId()]];
		$areaId = $this->areaOfSchedule($resource->getScheduleId());
		foreach ($areaId === null ? [] : $this->areaTree()->path($areaId) as $member) {
			$scopes[] = [AdminScope::Area, $member];
		}
		$scopes[] = [AdminScope::App, null];

		$assignments = [];
		foreach ($scopes as [$scope, $scopeId]) {
			array_push($assignments, ...$this->admins->findByScope($scope, $scopeId));
		}
		if ($assignments === []) {
			$assignment = new AdminAssignment();
			$assignment->setPrincipalTypeEnum(PrincipalType::Group);
			$assignment->setPrincipalId(self::NEXTCLOUD_ADMIN_GROUP);
			$assignments = [$assignment];
		}
		$users = [];
		foreach ($assignments as $assignment) {
			$members = $assignment->getPrincipalTypeEnum() === PrincipalType::User
				? array_filter([$this->userManager->get($assignment->getPrincipalId())])
				: $this->groupManager->get($assignment->getPrincipalId())?->getUsers() ?? [];
			foreach ($members as $user) {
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
	 * @throws ForbiddenException if the user is not an administrator of the area
	 */
	public function requireAreaAdmin(IUser $user, int $areaId): void {
		if (!$this->isAreaAdmin($user, $areaId)) {
			throw new ForbiddenException('Only administrators of this area may do this');
		}
	}

	/**
	 * @throws ForbiddenException if the user may not set up things in the area
	 */
	public function requireSetUpIn(IUser $user, ?int $areaId): void {
		if (!$this->maySetUpIn($user, $areaId)) {
			throw new ForbiddenException($areaId === null
				? 'Only Interspace administrators may do this outside of an area'
				: 'Only administrators of this area may do this');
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
	 * @throws ForbiddenException if the user does not administer the scope
	 */
	public function requireScopeAdmin(IUser $user, AdminScope $scope, ?int $scopeId): void {
		if (!$this->isScopeAdmin($user, $scope, $scopeId)) {
			throw new ForbiddenException('Only administrators of this ' . $scope->key() . ' may do this');
		}
	}

	/**
	 * @return list<AdminAssignment> groups first, then users
	 */
	public function adminAssignments(AdminScope $scope, ?int $scopeId = null): array {
		return $this->admins->findByScope($scope, $scope->needsScopeId() ? $scopeId : null);
	}

	/**
	 * Replace the administrators of a scope and log the change.
	 *
	 * @param list<string> $groupIds Nextcloud group ids
	 * @param list<string> $userIds Nextcloud user ids
	 * @param IUser|null $actor who changes the administrators, null for the system
	 * @return list<AdminAssignment> groups first, then users
	 * @throws ValidationException for unknown groups or users or a missing scope id
	 */
	public function setAdmins(AdminScope $scope, ?int $scopeId, array $groupIds, array $userIds = [], ?IUser $actor = null): array {
		$input = new InputReader([]);
		if ($scope->needsScopeId() && $scopeId === null) {
			$input->error('scopeId', InputReader::CODE_REQUIRED, 'An area, schedule or resource id is required for this scope');
		}
		$groupIds = array_values(array_unique($groupIds));
		foreach ($groupIds as $index => $groupId) {
			if (!$this->groupManager->groupExists($groupId)) {
				$input->error("groups.{$index}", self::CODE_UNKNOWN_GROUP, "Unknown group \"{$groupId}\"");
			}
		}
		$userIds = array_values(array_unique($userIds));
		foreach ($userIds as $index => $userId) {
			if (!$this->userManager->userExists($userId)) {
				$input->error("users.{$index}", self::CODE_UNKNOWN_USER, "Unknown user \"{$userId}\"");
			}
		}
		$input->throwIfInvalid();
		$scopeId = $scope->needsScopeId() ? $scopeId : null;

		$wanted = [];
		foreach ($groupIds as $groupId) {
			$wanted[self::principalKey(PrincipalType::Group, $groupId)] = [PrincipalType::Group, $groupId];
		}
		foreach ($userIds as $userId) {
			$wanted[self::principalKey(PrincipalType::User, $userId)] = [PrincipalType::User, $userId];
		}

		$changes = $this->atomic(function () use ($scope, $scopeId, $wanted): array {
			$removed = [];
			foreach ($this->admins->findByScope($scope, $scopeId) as $existing) {
				$key = self::principalKey($existing->getPrincipalTypeEnum(), $existing->getPrincipalId());
				if (isset($wanted[$key])) {
					unset($wanted[$key]);
				} else {
					$this->admins->delete($existing);
					$removed[] = $key;
				}
			}
			$added = [];
			foreach ($wanted as $key => [$type, $principalId]) {
				$assignment = new AdminAssignment();
				$assignment->setAdminScope($scope);
				$assignment->setScopeId($scopeId);
				$assignment->setPrincipalTypeEnum($type);
				$assignment->setPrincipalId($principalId);
				$this->admins->insert($assignment);
				$added[] = $key;
			}
			return ['added' => $added, 'removed' => $removed];
		}, $this->db);
		$this->forget();

		if ($changes['added'] !== [] || $changes['removed'] !== []) {
			$this->logger->info('Interspace administrators of {scope} {scopeId} changed by {actor}: added {added}, removed {removed}', [
				'app' => 'interspace',
				'actor' => $actor?->getUID() ?? 'system',
				'scope' => $scope->key(),
				'scopeId' => $scopeId ?? '-',
				'added' => $changes['added'] === [] ? '-' : implode(', ', $changes['added']),
				'removed' => $changes['removed'] === [] ? '-' : implode(', ', $changes['removed']),
			]);
		}
		return $this->admins->findByScope($scope, $scopeId);
	}

	/**
	 * Remove every administrator of a deleted area, schedule or resource.
	 */
	public function removeAdmins(AdminScope $scope, int $scopeId): void {
		$this->admins->deleteByScope($scope, $scopeId);
		$this->forget();
	}

	private function resourceAdmin(IUser $user, int $resourceId): bool {
		try {
			return $this->isResourceAdmin($user, $this->resources->findById($resourceId));
		} catch (DoesNotExistException) {
			return $this->isAppAdmin($user);
		}
	}

	private static function principalKey(PrincipalType $type, string $id): string {
		return $type->key() . ':' . $id;
	}

	/**
	 * @return list<string>
	 */
	private function groupIds(IUser $user): array {
		return $this->groupManager->getUserGroupIds($user);
	}
}
