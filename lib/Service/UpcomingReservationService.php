<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Db\ReservationSeriesMapper;
use OCA\Interspace\Db\SeriesResource;
use OCA\Interspace\Db\SeriesResourceMapper;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The next reservations of a user, e.g. for the dashboard.
 *
 * Covers series the user owns or takes part in that are approved or still waiting for approval.
 * Occurrences that already started are included until they end.
 */
final class UpcomingReservationService {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly ReservationMapper $reservations,
		private readonly ReservationSeriesMapper $series,
		private readonly SeriesResourceMapper $seriesResources,
		private readonly BookableResourceMapper $resources,
		private readonly ITimeFactory $timeFactory,
	) {
	}

	/**
	 * @param int<1, max> $limit
	 * @return list<UpcomingReservation> soonest first
	 */
	public function forUser(string $userId, int $limit): array {
		$reservations = $this->reservations->findUpcomingOf(
			$userId,
			$this->timeFactory->getTime(),
			[ReservationStatus::Approved, ReservationStatus::Pending],
			$limit,
		);
		if ($reservations === []) {
			return [];
		}
		$seriesIds = array_values(array_unique(array_map(static fn (Reservation $r): int => $r->getSeriesId(), $reservations)));

		$series = [];
		foreach ($this->series->findByIds($seriesIds) as $entry) {
			$series[$entry->getId()] = $entry;
		}
		$links = $this->seriesResources->findBySeriesIds($seriesIds);
		$names = [];
		foreach ($this->resources->findByIds(array_values(array_unique(array_map(static fn (SeriesResource $l): int => $l->getResourceId(), $links)))) as $resource) {
			$names[$resource->getId()] = $resource->getName();
		}
		$resourceNames = [];
		foreach ($links as $link) {
			$name = $names[$link->getResourceId()] ?? null;
			if ($name !== null) {
				$resourceNames[$link->getSeriesId()][] = $name;
			}
		}

		$upcoming = [];
		foreach ($reservations as $reservation) {
			$entry = $series[$reservation->getSeriesId()] ?? null;
			if ($entry !== null) {
				$upcoming[] = new UpcomingReservation($reservation, $entry, $resourceNames[$entry->getId()] ?? []);
			}
		}
		return $upcoming;
	}
}
