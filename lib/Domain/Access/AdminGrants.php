<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Access;

use OCA\Interspace\Domain\Area\AreaTree;

/**
 * What one user administers, with administrator rights inherited downwards:
 * app → area → sub-areas → schedule → resource.
 */
final readonly class AdminGrants {
	/** @var array<int, true> */
	private array $areas;
	/** @var array<int, true> */
	private array $schedules;
	/** @var array<int, true> */
	private array $resources;

	/**
	 * @param bool $app whether the user administers the whole app
	 * @param list<int> $areaIds areas the user administers directly
	 * @param list<int> $scheduleIds schedules the user administers directly
	 * @param list<int> $resourceIds resources the user administers directly
	 */
	public function __construct(
		public bool $app,
		private AreaTree $tree,
		array $areaIds = [],
		array $scheduleIds = [],
		array $resourceIds = [],
	) {
		$this->areas = array_fill_keys($areaIds, true);
		$this->schedules = array_fill_keys($scheduleIds, true);
		$this->resources = array_fill_keys($resourceIds, true);
	}

	public function isAreaAdmin(int $areaId): bool {
		if ($this->app) {
			return true;
		}
		foreach ($this->tree->path($areaId) as $member) {
			if (isset($this->areas[$member])) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param int|null $areaId area of the schedule, null for none
	 */
	public function isScheduleAdmin(int $scheduleId, ?int $areaId): bool {
		return $this->app
			|| isset($this->schedules[$scheduleId])
			|| ($areaId !== null && $this->isAreaAdmin($areaId));
	}

	/**
	 * @param int|null $areaId area of the resource's schedule, null for none
	 */
	public function isResourceAdmin(int $resourceId, int $scheduleId, ?int $areaId): bool {
		return isset($this->resources[$resourceId]) || $this->isScheduleAdmin($scheduleId, $areaId);
	}

	/**
	 * Every area the user administers, directly or through a parent area.
	 *
	 * @return list<int>
	 */
	public function administeredAreaIds(): array {
		if ($this->app) {
			return $this->tree->ids();
		}
		$ids = [];
		foreach (array_keys($this->areas) as $areaId) {
			foreach ($this->tree->subtree($areaId) as $member) {
				$ids[$member] = true;
			}
		}
		return array_keys($ids);
	}

	/**
	 * @return list<int> resources the user administers directly
	 */
	public function directResourceIds(): array {
		return array_keys($this->resources);
	}

	/**
	 * Whether the user administers anything at all.
	 */
	public function administersAnything(): bool {
		return $this->app || $this->areas !== [] || $this->schedules !== [] || $this->resources !== [];
	}
}
