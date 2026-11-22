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
 * @template-extends BaseMapper<Reservation>
 */
final class ReservationMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::RESERVATIONS, Reservation::class);
	}

	/**
	 * @return list<Reservation>
	 * @throws Exception
	 */
	public function findBySeries(int $seriesId): array {
		return $this->findWhereInt('series_id', $seriesId, 'starts_at');
	}

	/**
	 * Occupancy of the given resources that overlaps the half-open interval [$start, $end).
	 *
	 * Reservations that merely touch the interval (ending exactly at $start or starting
	 * exactly at $end) do not overlap.
	 *
	 * @param list<int> $resourceIds
	 * @param list<ReservationStatus> $statuses only series in one of these statuses are returned
	 * @param int|null $excludeSeriesId ignore this series, e.g. the one being edited
	 * @return list<ResourceBooking> ordered by start time, then resource
	 * @throws Exception
	 */
	public function findBookings(array $resourceIds, int $start, int $end, array $statuses, ?int $excludeSeriesId = null): array {
		if ($resourceIds === [] || $statuses === [] || $start >= $end) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('r.id', 'r.series_id', 'r.starts_at', 'r.ends_at', 'sr.resource_id', 's.status')
			->from(Table::RESERVATIONS, 'r')
			->innerJoin('r', Table::SERIES_RESOURCES, 'sr', $qb->expr()->eq('sr.series_id', 'r.series_id'))
			->innerJoin('r', Table::SERIES, 's', $qb->expr()->eq('s.id', 'r.series_id'))
			->where($qb->expr()->in('sr.resource_id', $qb->createNamedParameter($resourceIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->lt('r.starts_at', $qb->createNamedParameter($end, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gt('r.ends_at', $qb->createNamedParameter($start, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('s.status', $qb->createNamedParameter(
				array_map(static fn (ReservationStatus $status): int => $status->value, $statuses),
				IQueryBuilder::PARAM_INT_ARRAY,
			)));
		if ($excludeSeriesId !== null) {
			$qb->andWhere($qb->expr()->neq('r.series_id', $qb->createNamedParameter($excludeSeriesId, IQueryBuilder::PARAM_INT)));
		}
		$qb->orderBy('r.starts_at')->addOrderBy('sr.resource_id')->addOrderBy('r.id');
		return $this->bookingsOf($qb);
	}

	/**
	 * Occupancy by series of one owner that overlaps [start, end), e.g. for quotas.
	 *
	 * @param list<ReservationStatus> $statuses only series in one of these statuses are returned
	 * @return list<ResourceBooking> ordered by start time, then resource
	 * @throws Exception
	 */
	public function findBookingsOfOwner(string $ownerUid, int $start, int $end, array $statuses): array {
		if ($statuses === [] || $start >= $end) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('r.id', 'r.series_id', 'r.starts_at', 'r.ends_at', 'sr.resource_id', 's.status')
			->from(Table::RESERVATIONS, 'r')
			->innerJoin('r', Table::SERIES_RESOURCES, 'sr', $qb->expr()->eq('sr.series_id', 'r.series_id'))
			->innerJoin('r', Table::SERIES, 's', $qb->expr()->eq('s.id', 'r.series_id'))
			->where($qb->expr()->eq('s.owner_uid', $qb->createNamedParameter($ownerUid)))
			->andWhere($qb->expr()->lt('r.starts_at', $qb->createNamedParameter($end, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gt('r.ends_at', $qb->createNamedParameter($start, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('s.status', $qb->createNamedParameter(
				array_map(static fn (ReservationStatus $status): int => $status->value, $statuses),
				IQueryBuilder::PARAM_INT_ARRAY,
			)))
			->orderBy('r.starts_at')->addOrderBy('sr.resource_id')->addOrderBy('r.id');
		return $this->bookingsOf($qb);
	}

	/**
	 * @return list<ResourceBooking>
	 * @throws Exception
	 */
	private function bookingsOf(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$bookings = [];
		try {
			while (($row = $result->fetch()) !== false) {
				$bookings[] = new ResourceBooking(
					resourceId: self::intColumn($row, 'resource_id'),
					reservationId: self::intColumn($row, 'id'),
					seriesId: self::intColumn($row, 'series_id'),
					startsAt: self::intColumn($row, 'starts_at'),
					endsAt: self::intColumn($row, 'ends_at'),
					status: ReservationStatus::from(self::intColumn($row, 'status')),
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
	public function deleteBySeries(int $seriesId): int {
		return $this->deleteWhereInt('series_id', $seriesId);
	}
}
