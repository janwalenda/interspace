<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\ResourceGroup;
use OCA\Interspace\Db\ResourceGroupMapper;
use OCA\Interspace\Db\ResourceType;
use OCA\Interspace\Db\ResourceTypeMapper;
use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\InputReader;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\TTransactional;
use OCP\IDBConnection;

/**
 * Resource types and the hierarchical tree of resource groups.
 */
final class ResourceCatalogService {
	use TTransactional;

	public const MAX_NAME_LENGTH = 255;
	public const CODE_CYCLE = 'cycle';
	public const CODE_UNKNOWN_PARENT = 'unknown_parent';

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly ResourceTypeMapper $types,
		private readonly ResourceGroupMapper $groups,
		private readonly BookableResourceMapper $resources,
		private readonly AttributeService $attributes,
		private readonly IDBConnection $db,
	) {
	}

	/**
	 * @return list<ResourceType>
	 */
	public function types(): array {
		return $this->types->findAll();
	}

	/**
	 * @param array<array-key, mixed>|null $attributes custom attribute values; null sets none
	 * @throws ValidationException
	 */
	public function createType(string $name, ?string $description, ?array $attributes = null): ResourceType {
		$type = $this->applyType(new ResourceType(), $name, $description);
		$values = $this->attributes->validate(AttributeEntity::ResourceType, $attributes ?? [], true);
		return $this->atomic(function () use ($type, $values): ResourceType {
			$type = $this->types->insert($type);
			$this->attributes->store(AttributeEntity::ResourceType, $type->getId(), $values);
			return $type;
		}, $this->db);
	}

	/**
	 * @param array<array-key, mixed>|null $attributes custom attribute values; null keeps the current ones
	 * @throws NotFoundException
	 * @throws ValidationException
	 */
	public function updateType(int $id, string $name, ?string $description, ?array $attributes = null): ResourceType {
		$type = $this->applyType($this->findType($id), $name, $description);
		$stored = $this->attributes->valuesOf(AttributeEntity::ResourceType, [$id])[$id] ?? [];
		$values = $this->attributes->validate(AttributeEntity::ResourceType, $attributes, true, $stored);
		return $this->atomic(function () use ($type, $values): ResourceType {
			$type = $this->types->update($type);
			$this->attributes->store(AttributeEntity::ResourceType, $type->getId(), $values);
			return $type;
		}, $this->db);
	}

	/**
	 * @throws NotFoundException
	 * @throws ConflictException if resources use the type
	 */
	public function deleteType(int $id): void {
		$type = $this->findType($id);
		if ($this->resources->existsWithType($id)) {
			throw new ConflictException('Resources still use this type');
		}
		$this->atomic(function () use ($type): void {
			$this->attributes->forget(AttributeEntity::ResourceType, $type->getId());
			$this->types->delete($type);
		}, $this->db);
	}

	/**
	 * @return list<ResourceGroup>
	 */
	public function groups(): array {
		return $this->groups->findAll();
	}

	/**
	 * @throws ValidationException
	 */
	public function createGroup(string $name, ?int $parentId): ResourceGroup {
		return $this->groups->insert($this->applyGroup(new ResourceGroup(), null, $name, $parentId));
	}

	/**
	 * @throws NotFoundException
	 * @throws ValidationException for an unknown parent or a cycle
	 */
	public function updateGroup(int $id, string $name, ?int $parentId): ResourceGroup {
		return $this->groups->update($this->applyGroup($this->findGroup($id), $id, $name, $parentId));
	}

	/**
	 * @throws NotFoundException
	 * @throws ConflictException if the group has resources or subgroups
	 */
	public function deleteGroup(int $id): void {
		$group = $this->findGroup($id);
		if ($this->resources->existsInGroup($id) || $this->groups->findChildren($id) !== []) {
			throw new ConflictException('The group still contains resources or subgroups');
		}
		$this->groups->delete($group);
	}

	/**
	 * @throws NotFoundException
	 */
	private function findType(int $id): ResourceType {
		try {
			return $this->types->findById($id);
		} catch (DoesNotExistException) {
			throw NotFoundException::entity('Resource type', $id);
		}
	}

	/**
	 * @throws NotFoundException
	 */
	private function findGroup(int $id): ResourceGroup {
		try {
			return $this->groups->findById($id);
		} catch (DoesNotExistException) {
			throw NotFoundException::entity('Resource group', $id);
		}
	}

	/**
	 * @throws ValidationException
	 */
	private function applyType(ResourceType $type, string $name, ?string $description): ResourceType {
		$input = new InputReader(['name' => $name, 'description' => $description]);
		$type->setName($input->requiredString('name', self::MAX_NAME_LENGTH));
		$type->setDescription($input->optionalString('description'));
		$input->throwIfInvalid();
		return $type;
	}

	/**
	 * @throws ValidationException
	 */
	/**
	 * @param int|null $ownId id of the group being updated, null for a new group
	 */
	private function applyGroup(ResourceGroup $group, ?int $ownId, string $name, ?int $parentId): ResourceGroup {
		$input = new InputReader(['name' => $name]);
		$group->setName($input->requiredString('name', self::MAX_NAME_LENGTH));
		if ($parentId !== null) {
			$this->validateParent($input, $ownId, $parentId);
		}
		$input->throwIfInvalid();
		$group->setParentId($parentId);
		return $group;
	}

	/**
	 * The parent must exist and must not be the group itself or one of its descendants.
	 */
	private function validateParent(InputReader $input, ?int $ownId, int $parentId): void {
		$visited = [];
		$currentId = $parentId;
		while ($currentId !== null) {
			if ($currentId === $ownId) {
				$input->error('parentId', self::CODE_CYCLE, 'A group cannot be placed inside itself or one of its subgroups');
				return;
			}
			if (isset($visited[$currentId])) {
				return;
			}
			$visited[$currentId] = true;
			try {
				$currentId = $this->groups->findById($currentId)->getParentId();
			} catch (DoesNotExistException) {
				$input->error('parentId', self::CODE_UNKNOWN_PARENT, "Resource group {$parentId} does not exist");
				return;
			}
		}
	}
}
