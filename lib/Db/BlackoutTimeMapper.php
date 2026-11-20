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
 * @template-extends BaseMapper<BlackoutTime>
 */
final class BlackoutTimeMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::BLACKOUT_TIMES, BlackoutTime::class);
	}

	/**
	 * Occurrences of blackouts that overlap [start, end) on the given resources.
	 *
	 * @param list<int> $resourceIds
	 * @return list<BlackoutTime> ordered by start, then resource
	 * @throws Exception
	 */
	public function findOverlapping(array $resourceIds, int $start, int $end): array {
		if ($resourceIds === [] || $start >= $end) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->in('resource_id', $qb->createNamedParameter($resourceIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->lt('starts_at', $qb->createNamedParameter($end, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gt('ends_at', $qb->createNamedParameter($start, IQueryBuilder::PARAM_INT)))
			->orderBy('starts_at')
			->addOrderBy('resource_id');
		return $this->findEntities($qb);
	}

	/**
	 * @return list<BlackoutTime> ordered by start, then resource
	 * @throws Exception
	 */
	public function findByBlackout(int $blackoutId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('blackout_id', $qb->createNamedParameter($blackoutId, IQueryBuilder::PARAM_INT)))
			->orderBy('starts_at')
			->addOrderBy('resource_id');
		return $this->findEntities($qb);
	}

	/**
	 * @throws Exception
	 */
	public function deleteByBlackout(int $blackoutId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('blackout_id', $qb->createNamedParameter($blackoutId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	/**
	 * @throws Exception
	 */
	public function deleteByResource(int $resourceId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('resource_id', $qb->createNamedParameter($resourceId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}
}
