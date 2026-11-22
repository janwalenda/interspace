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
 * @template-extends BaseMapper<Quota>
 */
final class QuotaMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::QUOTAS, Quota::class);
	}

	/**
	 * @return list<Quota>
	 * @throws Exception
	 */
	public function findAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())->orderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * @throws Exception
	 */
	public function deleteByGroup(string $groupId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())->where($qb->expr()->eq('group_id', $qb->createNamedParameter($groupId)));
		$qb->executeStatement();
	}

	/**
	 * @throws Exception
	 */
	public function deleteByResource(int $resourceId): void {
		$this->deleteWhereInt('resource_id', $resourceId);
	}

	/**
	 * @throws Exception
	 */
	public function deleteBySchedule(int $scheduleId): void {
		$this->deleteWhereInt('schedule_id', $scheduleId);
	}
}
