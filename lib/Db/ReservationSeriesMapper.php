<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<ReservationSeries>
 */
final class ReservationSeriesMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::SERIES, ReservationSeries::class);
	}

	/**
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 * @throws Exception
	 */
	public function findByReference(string $reference): ReservationSeries {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('reference', $qb->createNamedParameter($reference)));
		return $this->findEntity($qb);
	}

	/**
	 * @param list<int> $ids
	 * @return list<ReservationSeries>
	 * @throws Exception
	 */
	public function findByIds(array $ids): array {
		return $this->findWhereIntIn('id', $ids, 'id');
	}

	/**
	 * Series in the given status that book at least one of the resources, oldest first.
	 *
	 * @param list<int> $resourceIds
	 * @return list<ReservationSeries>
	 * @throws Exception
	 */
	public function findByStatusForResources(ReservationStatus $status, array $resourceIds): array {
		if ($resourceIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('s.*')
			->from($this->getTableName(), 's')
			->innerJoin('s', Table::SERIES_RESOURCES, 'sr', $qb->expr()->eq('sr.series_id', 's.id'))
			->where($qb->expr()->eq('s.status', $qb->createNamedParameter($status->value, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('sr.resource_id', $qb->createNamedParameter($resourceIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->orderBy('s.created_at')
			->addOrderBy('s.id');
		return $this->findEntities($qb);
	}

	/**
	 * @return list<ReservationSeries>
	 * @throws Exception
	 */
	public function findByOwner(string $ownerUid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('owner_uid', $qb->createNamedParameter($ownerUid)))
			->orderBy('id');
		return $this->findEntities($qb);
	}
}
