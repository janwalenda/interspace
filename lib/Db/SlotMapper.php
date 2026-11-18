<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<Slot>
 */
final class SlotMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::SLOTS, Slot::class);
	}

	/**
	 * Slots of a schedule ordered by weekday (every-day slots first) and start time.
	 *
	 * @return list<Slot>
	 * @throws Exception
	 */
	public function findBySchedule(int $scheduleId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('schedule_id', $qb->createNamedParameter($scheduleId, IQueryBuilder::PARAM_INT)))
			->orderBy('weekday')
			->addOrderBy('start_minute')
			->addOrderBy('id');
		$slots = $this->findEntities($qb);
		// Databases disagree on where NULL sorts; every-day slots (weekday NULL) always come first.
		usort($slots, static fn (Slot $a, Slot $b): int => [$a->getWeekday() ?? 0, $a->getStartMinute(), $a->getId()] <=> [$b->getWeekday() ?? 0, $b->getStartMinute(), $b->getId()]);
		return $slots;
	}

	/**
	 * @throws Exception
	 */
	public function deleteBySchedule(int $scheduleId): int {
		return $this->deleteWhereInt('schedule_id', $scheduleId);
	}
}
