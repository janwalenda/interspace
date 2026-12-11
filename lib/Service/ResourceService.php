<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Calendar\RoomDirectory;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\Permission;
use OCA\Interspace\Db\PermissionMapper;
use OCA\Interspace\Db\QuotaMapper;
use OCA\Interspace\Db\ResourceAccessoryMapper;
use OCA\Interspace\Db\ResourceGroupMapper;
use OCA\Interspace\Db\ResourceTypeMapper;
use OCA\Interspace\Db\ScheduleMapper;
use OCA\Interspace\Db\SeriesResourceMapper;
use OCA\Interspace\Db\WaitlistRequestMapper;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\InputReader;
use OCA\Interspace\Service\Input\PermissionInput;
use OCA\Interspace\Service\Input\ResourceInput;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Manages bookable resources and their permission entries.
 */
final class ResourceService {
	use TTransactional;

	public const CODE_UNKNOWN_REFERENCE = 'unknown_reference';
	public const CODE_UNKNOWN_PRINCIPAL = 'unknown_principal';

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly QuotaMapper $quotas,
		private readonly BookableResourceMapper $resources,
		private readonly ScheduleMapper $schedules,
		private readonly ResourceTypeMapper $types,
		private readonly ResourceGroupMapper $groups,
		private readonly SeriesResourceMapper $seriesResources,
		private readonly PermissionMapper $permissions,
		private readonly PermissionService $access,
		private readonly IUserManager $userManager,
		private readonly IGroupManager $groupManager,
		private readonly RoomDirectory $rooms,
		private readonly BlackoutService $blackouts,
		private readonly ResourceAccessoryMapper $accessoryBindings,
		private readonly AttributeService $attributes,
		private readonly WaitlistRequestMapper $waitlist,
		private readonly ITimeFactory $time,
		private readonly IDBConnection $db,
	) {
	}

	/**
	 * All resources including hidden ones; callers filter by visibility.
	 *
	 * @return list<BookableResource>
	 */
	public function findAll(): array {
		return $this->resources->findAll(includeHidden: true);
	}

	/**
	 * @throws NotFoundException
	 */
	public function find(int $id): BookableResource {
		try {
			return $this->resources->findById($id);
		} catch (DoesNotExistException) {
			throw NotFoundException::entity('Resource', $id);
		}
	}

	/**
	 * @param array<array-key, mixed>|null $attributes custom attribute values; null sets none
	 * @throws ValidationException for unknown schedule, type or group, or invalid attributes
	 */
	public function create(ResourceInput $input, ?array $attributes = null): BookableResource {
		$this->validateReferences($input);
		$values = $this->attributes->validate(AttributeEntity::Resource, $attributes ?? [], true);
		$resource = new BookableResource();
		$resource->setCreatedAt($this->time->getTime());
		$resource = $this->atomic(function () use ($resource, $input, $values): BookableResource {
			$resource = $this->resources->insert($this->apply($resource, $input));
			$this->attributes->store(AttributeEntity::Resource, $resource->getId(), $values);
			return $resource;
		}, $this->db);
		$this->rooms->refresh();
		return $resource;
	}

	/**
	 * @param array<array-key, mixed>|null $attributes custom attribute values; null keeps the current ones
	 * @throws NotFoundException
	 * @throws ValidationException for unknown schedule, type or group, or invalid attributes
	 */
	public function update(int $id, ResourceInput $input, ?array $attributes = null): BookableResource {
		$resource = $this->find($id);
		$this->validateReferences($input);
		$stored = $this->attributes->valuesOf(AttributeEntity::Resource, [$id])[$id] ?? [];
		$values = $this->attributes->validate(AttributeEntity::Resource, $attributes, true, $stored);
		$resource = $this->atomic(function () use ($resource, $input, $values): BookableResource {
			$resource = $this->resources->update($this->apply($resource, $input));
			$this->attributes->store(AttributeEntity::Resource, $resource->getId(), $values);
			return $resource;
		}, $this->db);
		$this->rooms->refresh();
		return $resource;
	}

	/**
	 * Delete a resource that was never booked, together with its permissions, administrator groups
	 * accessory bindings and attribute values.
	 *
	 * @throws NotFoundException
	 * @throws ConflictException if reservations reference the resource
	 */
	public function delete(int $id): void {
		$resource = $this->find($id);
		if ($this->seriesResources->existsForResource($id)) {
			throw new ConflictException('The resource has reservations; set it to hidden or unavailable instead');
		}
		$this->atomic(function () use ($resource): void {
			$this->permissions->deleteByResource($resource->getId());
			$this->access->setAdminGroups(AdminScope::Resource, $resource->getId(), []);
			$this->blackouts->forgetResource($resource->getId());
			$this->quotas->deleteByResource($resource->getId());
			$this->accessoryBindings->deleteByResource($resource->getId());
			$this->attributes->forget(AttributeEntity::Resource, $resource->getId());
			$this->waitlist->deleteByResource($resource->getId());
			$this->resources->delete($resource);
		}, $this->db);
		$this->rooms->refresh();
	}

	/**
	 * @return list<Permission>
	 * @throws NotFoundException
	 */
	public function permissions(int $resourceId): array {
		$this->find($resourceId);
		return $this->permissions->findByResource($resourceId);
	}

	/**
	 * Replace the permission entries of a resource. An empty list opens it to every signed-in user.
	 *
	 * @param list<PermissionInput> $entries
	 * @return list<Permission>
	 * @throws NotFoundException
	 * @throws ValidationException for unknown users or groups
	 */
	public function setPermissions(int $resourceId, array $entries): array {
		$this->find($resourceId);
		$input = new InputReader([]);
		foreach ($entries as $index => $entry) {
			$exists = $entry->type === PrincipalType::User
				? $this->userManager->userExists($entry->principalId)
				: $this->groupManager->groupExists($entry->principalId);
			if (!$exists) {
				$input->error("permissions.{$index}.id", self::CODE_UNKNOWN_PRINCIPAL, "Unknown {$entry->type->key()} \"{$entry->principalId}\"");
			}
		}
		$input->throwIfInvalid();

		$saved = $this->atomic(function () use ($resourceId, $entries): array {
			$this->permissions->deleteByResource($resourceId);
			$saved = [];
			foreach ($entries as $entry) {
				$permission = new Permission();
				$permission->setResourceId($resourceId);
				$permission->setPrincipalTypeEnum($entry->type);
				$permission->setPrincipalId($entry->principalId);
				$permission->setPermissionLevel($entry->level);
				$saved[] = $this->permissions->insert($permission);
			}
			return $saved;
		}, $this->db);
		// Permissions decide which groups see the room in Nextcloud's directory.
		$this->rooms->refresh();
		return $saved;
	}

	/**
	 * @throws ValidationException
	 */
	private function validateReferences(ResourceInput $input): void {
		$errors = new InputReader([]);
		if (!$this->exists(fn () => $this->schedules->findById($input->scheduleId))) {
			$errors->error('scheduleId', self::CODE_UNKNOWN_REFERENCE, "Schedule {$input->scheduleId} does not exist");
		}
		if ($input->typeId !== null && !$this->exists(fn () => $this->types->findById($input->typeId))) {
			$errors->error('typeId', self::CODE_UNKNOWN_REFERENCE, "Resource type {$input->typeId} does not exist");
		}
		if ($input->groupId !== null && !$this->exists(fn () => $this->groups->findById($input->groupId))) {
			$errors->error('groupId', self::CODE_UNKNOWN_REFERENCE, "Resource group {$input->groupId} does not exist");
		}
		$errors->throwIfInvalid();
	}

	/**
	 * @param callable(): mixed $find
	 */
	private function exists(callable $find): bool {
		try {
			$find();
			return true;
		} catch (DoesNotExistException) {
			return false;
		}
	}

	private function apply(BookableResource $resource, ResourceInput $input): BookableResource {
		$resource->setScheduleId($input->scheduleId);
		$resource->setTypeId($input->typeId);
		$resource->setGroupId($input->groupId);
		$resource->setName($input->name);
		$resource->setDescription($input->description);
		$resource->setLocation($input->location);
		$resource->setResourceStatus($input->status);
		$resource->setStatusReason($input->statusReason);
		$resource->setMinDuration($input->minDuration);
		$resource->setMaxDuration($input->maxDuration);
		$resource->setMinNotice($input->minNotice);
		$resource->setMaxNotice($input->maxNotice);
		$resource->setBufferTime($input->bufferTime);
		$resource->setMaxParticipants($input->maxParticipants);
		$resource->setAllowMultiDay($input->allowMultiDay);
		$resource->setRequiresApproval($input->requiresApproval);
		$resource->setRequiresCheckIn($input->requiresCheckIn);
		$resource->setAutoReleaseAfter($input->autoReleaseAfter);
		$resource->setColor($input->color);
		$resource->setSortOrder($input->sortOrder);
		$resource->setUpdatedAt($this->time->getTime());
		return $resource;
	}
}
