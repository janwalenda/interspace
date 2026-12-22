<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCP\DB\Exception;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<Schedule>
 */
final class ScheduleMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::SCHEDULES, Schedule::class);
	}

	/**
	 * @return list<Schedule>
	 * @throws Exception
	 */
	public function findAll(): array {
		return $this->findAllOrderedBy('name');
	}

	/**
	 * The area of every schedule.
	 *
	 * @return array<int, ?int> schedule id => area id, null for schedules without an area
	 * @throws Exception
	 */
	public function areaIds(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'area_id')->from($this->getTableName());
		$result = $qb->executeQuery();
		$areas = [];
		try {
			while (($row = $result->fetch()) !== false) {
				$areas[self::intColumn($row, 'id')] = $row['area_id'] === null ? null : self::intColumn($row, 'area_id');
			}
		} finally {
			$result->closeCursor();
		}
		return $areas;
	}

	/**
	 * @throws Exception
	 */
	public function existsInArea(int $areaId): bool {
		return $this->existsWhereInt('area_id', $areaId);
	}
}
