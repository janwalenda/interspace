<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<SeriesAccessory>
 */
final class SeriesAccessoryMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::SERIES_ACCESSORIES, SeriesAccessory::class);
	}

	/**
	 * @return list<SeriesAccessory> ordered by accessory
	 * @throws Exception
	 */
	public function findBySeries(int $seriesId): array {
		return $this->findWhereInt('series_id', $seriesId, 'accessory_id');
	}

	/**
	 * Occurrences in [start, end) of series in the given statuses that use the accessories.
	 *
	 * @param list<int> $accessoryIds
	 * @param list<ReservationStatus> $statuses
	 * @return list<AccessoryBooking> ordered by start
	 * @throws Exception
	 */
	public function findBookings(array $accessoryIds, int $start, int $end, array $statuses): array {
		if ($accessoryIds === [] || $statuses === [] || $start >= $end) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('r.id', 'r.starts_at', 'r.ends_at', 'sa.accessory_id', 'sa.quantity')
			->from(Table::RESERVATIONS, 'r')
			->innerJoin('r', Table::SERIES_ACCESSORIES, 'sa', $qb->expr()->eq('sa.series_id', 'r.series_id'))
			->innerJoin('r', Table::SERIES, 's', $qb->expr()->eq('s.id', 'r.series_id'))
			->where($qb->expr()->in('sa.accessory_id', $qb->createNamedParameter($accessoryIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->lt('r.starts_at', $qb->createNamedParameter($end, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gt('r.ends_at', $qb->createNamedParameter($start, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('s.status', $qb->createNamedParameter(
				array_map(static fn (ReservationStatus $status): int => $status->value, $statuses),
				IQueryBuilder::PARAM_INT_ARRAY,
			)))
			->orderBy('r.starts_at')
			->addOrderBy('r.id');

		$result = $qb->executeQuery();
		$bookings = [];
		try {
			while (($row = $result->fetch()) !== false) {
				$bookings[] = new AccessoryBooking(
					accessoryId: self::intColumn($row, 'accessory_id'),
					reservationId: self::intColumn($row, 'id'),
					startsAt: self::intColumn($row, 'starts_at'),
					endsAt: self::intColumn($row, 'ends_at'),
					quantity: self::intColumn($row, 'quantity'),
				);
			}
		} finally {
			$result->closeCursor();
		}
		return $bookings;
	}

	/**
	 * @throws Exception
	 */
	public function deleteBySeries(int $seriesId): void {
		$this->deleteWhereInt('series_id', $seriesId);
	}

	/**
	 * @throws Exception
	 */
	public function deleteByAccessory(int $accessoryId): void {
		$this->deleteWhereInt('accessory_id', $accessoryId);
	}
}
