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
 * @template-extends BaseMapper<WaitlistRequest>
 */
final class WaitlistRequestMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::WAITLIST, WaitlistRequest::class);
	}

	/**
	 * @return list<WaitlistRequest> ordered by start
	 * @throws Exception
	 */
	public function findByUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('starts_at')
			->addOrderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * The user's request for exactly this time of the resource, if any.
	 *
	 * @throws Exception
	 */
	public function findSame(string $userId, int $resourceId, int $start, int $end): ?WaitlistRequest {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('resource_id', $qb->createNamedParameter($resourceId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('starts_at', $qb->createNamedParameter($start, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('ends_at', $qb->createNamedParameter($end, IQueryBuilder::PARAM_INT)));
		return $this->findEntities($qb)[0] ?? null;
	}

	/**
	 * All requests, or those for the given resources, ordered by resource and creation.
	 *
	 * @param list<int>|null $resourceIds
	 * @return list<WaitlistRequest>
	 * @throws Exception
	 */
	public function findForResources(?array $resourceIds): array {
		if ($resourceIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		if ($resourceIds !== null) {
			$qb->where($qb->expr()->in('resource_id', $qb->createNamedParameter($resourceIds, IQueryBuilder::PARAM_INT_ARRAY)));
		}
		$qb->orderBy('resource_id')->addOrderBy('created_at')->addOrderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * @throws Exception
	 */
	public function countByUser(string $userId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id', 'count'))
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		try {
			$row = $result->fetch();
			return is_array($row) ? self::intColumn($row, 'count') : 0;
		} finally {
			$result->closeCursor();
		}
	}

	/**
	 * Delete requests whose time has started.
	 *
	 * @throws Exception
	 */
	public function deleteStartedBefore(int $now): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->lte('starts_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	/**
	 * Delete a request by ID.
	 *
	 * @return bool false if somebody else deleted it first
	 * @throws Exception
	 */
	public function deleteRequest(int $id): bool {
		return $this->deleteWhereInt('id', $id) > 0;
	}

	/**
	 * @throws Exception
	 */
	public function deleteByUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$qb->executeStatement();
	}

	/**
	 * @throws Exception
	 */
	public function deleteByResource(int $resourceId): void {
		$this->deleteWhereInt('resource_id', $resourceId);
	}
}
