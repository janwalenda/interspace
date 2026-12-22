<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\Area;
use OCA\Interspace\Db\AreaMapper;
use OCA\Interspace\Db\ScheduleMapper;
use OCA\Interspace\Domain\Area\AreaTree;
use OCA\Interspace\Domain\Area\InvalidAreaTreeException;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\AreaInput;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;

/**
 * Manages the tree of areas. Authorization is the caller's job.
 */
final class AreaService {
	use TTransactional;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly AreaMapper $areas,
		private readonly ScheduleMapper $schedules,
		private readonly PermissionService $access,
		private readonly ITimeFactory $time,
		private readonly IDBConnection $db,
	) {
	}

	/**
	 * @return list<Area> ordered by sort order and name
	 */
	public function findAll(): array {
		return $this->areas->findAll();
	}

	/**
	 * @throws NotFoundException
	 */
	public function find(int $id): Area {
		try {
			return $this->areas->findById($id);
		} catch (DoesNotExistException) {
			throw NotFoundException::entity('Area', $id);
		}
	}

	/**
	 * @throws ValidationException for an unknown parent or a tree that would become too deep
	 */
	public function create(AreaInput $input): Area {
		$this->checkTree(fn () => $this->tree()->checkNewChild($input->parentId));
		$area = new Area();
		$area->setCreatedAt($this->time->getTime());
		$area = $this->areas->insert($this->apply($area, $input));
		$this->access->forget();
		return $area;
	}

	/**
	 * @throws NotFoundException
	 * @throws ValidationException for an unknown parent, a cycle or a tree that would become too deep
	 */
	public function update(int $id, AreaInput $input): Area {
		$area = $this->find($id);
		if ($input->parentId !== $area->getParentId()) {
			$this->checkTree(fn () => $this->tree()->checkMove($id, $input->parentId));
		}
		$area = $this->areas->update($this->apply($area, $input));
		$this->access->forget();
		return $area;
	}

	/**
	 * Delete an empty area together with its administrator assignments.
	 *
	 * @throws NotFoundException
	 * @throws ConflictException if the area still has sub-areas or schedules
	 */
	public function delete(int $id): void {
		$area = $this->find($id);
		if ($this->areas->hasChildren($id)) {
			throw new ConflictException('The area still has sub-areas; move or delete them first');
		}
		if ($this->schedules->existsInArea($id)) {
			throw new ConflictException('The area still has schedules; move or delete them first');
		}
		$this->atomic(function () use ($area): void {
			$this->access->removeAdmins(AdminScope::Area, $area->getId());
			$this->areas->delete($area);
		}, $this->db);
		$this->access->forget();
	}

	/**
	 * @throws ValidationException for an unknown area
	 */
	public function requireExisting(?int $areaId, string $field): void {
		if ($areaId !== null && !$this->tree()->has($areaId)) {
			throw ValidationException::single($field, InvalidAreaTreeException::UNKNOWN_PARENT, "Area {$areaId} does not exist");
		}
	}

	private function tree(): AreaTree {
		$this->access->forget();
		return $this->access->areaTree();
	}

	/**
	 * @param callable(): void $check
	 * @throws ValidationException
	 */
	private function checkTree(callable $check): void {
		try {
			$check();
		} catch (InvalidAreaTreeException $e) {
			throw ValidationException::single('parentId', $e->reason, $e->getMessage());
		}
	}

	private function apply(Area $area, AreaInput $input): Area {
		$area->setParentId($input->parentId);
		$area->setName($input->name);
		$area->setDescription($input->description);
		$area->setSortOrder($input->sortOrder);
		$area->setUpdatedAt($this->time->getTime());
		return $area;
	}
}
