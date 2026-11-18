<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\DB\Exception;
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
}
