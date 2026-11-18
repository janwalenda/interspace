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
}
