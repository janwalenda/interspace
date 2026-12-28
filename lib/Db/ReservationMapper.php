<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\CheckIn\ReleaseCandidate;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Domain\Reminder\ReminderCandidate;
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
	 * Occurrences that have not ended yet, of series the user owns or takes part in, soonest first.
	 *
	 * @param list<ReservationStatus> $statuses only series in one of these statuses are returned
	 * @param int<1, max> $limit
	 * @return list<Reservation>
	 * @throws Exception
	 */
	public function findUpcomingOf(string $userId, int $now, array $statuses, int $limit): array {
		if ($statuses === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$user = $qb->createNamedParameter($userId);
		$qb->selectDistinct(['r.id', 'r.series_id', 'r.starts_at', 'r.ends_at', 'r.checked_in_at', 'r.checked_out_at'])
			->from(Table::RESERVATIONS, 'r')
			->innerJoin('r', Table::SERIES, 's', $qb->expr()->eq('s.id', 'r.series_id'))
			->leftJoin('r', Table::PARTICIPANTS, 'p', $qb->expr()->andX(
				$qb->expr()->eq('p.series_id', 'r.series_id'),
				$qb->expr()->eq('p.user_id', $user),
			))
			->where($qb->expr()->orX($qb->expr()->eq('s.owner_uid', $user), $qb->expr()->isNotNull('p.id')))
			->andWhere($qb->expr()->gt('r.ends_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('s.status', $qb->createNamedParameter(
				array_map(static fn (ReservationStatus $status): int => $status->value, $statuses),
				IQueryBuilder::PARAM_INT_ARRAY,
			)))
			->orderBy('r.starts_at')->addOrderBy('r.id')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	/**
	 * Approved occurrences whose series asks for a reminder that may be due within the horizons.
	 *
	 * @param int $now occurrences that started (or ended) before now are left out
	 * @param int $startHorizon latest start whose reminder may be due
	 * @param int $endHorizon latest end whose reminder may be due
	 * @return list<ReminderCandidate>
	 * @throws Exception
	 */
	public function findReminderCandidates(int $now, int $startHorizon, int $endHorizon): array {
		$qb = $this->db->getQueryBuilder();
		$now = $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT);
		$qb->select('r.id', 'r.series_id', 'r.starts_at', 'r.ends_at', 's.reminder_start', 's.reminder_end')
			->from(Table::RESERVATIONS, 'r')
			->innerJoin('r', Table::SERIES, 's', $qb->expr()->eq('s.id', 'r.series_id'))
			->where($qb->expr()->eq('s.status', $qb->createNamedParameter(ReservationStatus::Approved->value, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->andX(
					$qb->expr()->isNotNull('s.reminder_start'),
					$qb->expr()->gt('r.starts_at', $now),
					$qb->expr()->lte('r.starts_at', $qb->createNamedParameter($startHorizon, IQueryBuilder::PARAM_INT)),
				),
				$qb->expr()->andX(
					$qb->expr()->isNotNull('s.reminder_end'),
					$qb->expr()->gt('r.ends_at', $now),
					$qb->expr()->lte('r.ends_at', $qb->createNamedParameter($endHorizon, IQueryBuilder::PARAM_INT)),
				),
			))
			->orderBy('r.starts_at')
			->addOrderBy('r.id');
		$result = $qb->executeQuery();
		$candidates = [];
		try {
			while (($row = $result->fetch()) !== false) {
				$candidates[] = new ReminderCandidate(
					reservationId: self::intColumn($row, 'id'),
					seriesId: self::intColumn($row, 'series_id'),
					start: self::intColumn($row, 'starts_at'),
					end: self::intColumn($row, 'ends_at'),
					beforeStart: ($row['reminder_start'] ?? null) === null ? null : self::intColumn($row, 'reminder_start'),
					beforeEnd: ($row['reminder_end'] ?? null) === null ? null : self::intColumn($row, 'reminder_end'),
				);
			}
		} finally {
			$result->closeCursor();
		}
		return $candidates;
	}

	/**
	 * Running approved occurrences nobody checked in to, on resources that release such reservations.
	 *
	 * @return list<ReleaseCandidate>
	 * @throws Exception
	 */
	public function findReleaseCandidates(int $now): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('r.id', 'r.starts_at', 'r.ends_at', 'res.auto_release_after')
			->from(Table::RESERVATIONS, 'r')
			->innerJoin('r', Table::SERIES, 's', $qb->expr()->eq('s.id', 'r.series_id'))
			->innerJoin('r', Table::SERIES_RESOURCES, 'sr', $qb->expr()->eq('sr.series_id', 'r.series_id'))
			->innerJoin('sr', Table::RESOURCES, 'res', $qb->expr()->eq('res.id', 'sr.resource_id'))
			->where($qb->expr()->eq('s.status', $qb->createNamedParameter(ReservationStatus::Approved->value, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('r.checked_in_at'))
			->andWhere($qb->expr()->lte('r.starts_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gt('r.ends_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('res.requires_check_in', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->isNotNull('res.auto_release_after'))
			->orderBy('r.id');
		$result = $qb->executeQuery();
		/** @var array<int, ReleaseCandidate> $candidates */
		$candidates = [];
		try {
			while (($row = $result->fetch()) !== false) {
				$id = self::intColumn($row, 'id');
				$minutes = self::intColumn($row, 'auto_release_after');
				$known = $candidates[$id] ?? null;
				if ($known === null || $minutes < $known->autoReleaseAfter) {
					$candidates[$id] = new ReleaseCandidate($id, self::intColumn($row, 'starts_at'), self::intColumn($row, 'ends_at'), $minutes);
				}
			}
		} finally {
			$result->closeCursor();
		}
		return array_values($candidates);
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
