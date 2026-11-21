<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\ParticipantMapper;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Db\ReservationSeries;
use OCA\Interspace\Db\ReservationSeriesMapper;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\L10N\IFactory;

/**
 * Reservations as calendar content, shared by iCalendar feeds and Nextcloud's calendar integration.
 *
 * Calendars cover the last 30 days and the next 365 days. Only approved and pending series appear.
 */
final class CalendarData {
	public const PAST_DAYS = 30;
	public const FUTURE_DAYS = 365;
	/** Title of reservations whose details are hidden, translated into the viewer's language */
	public const ANONYMOUS_TITLE = 'Reserved';
	private const SECONDS_PER_DAY = 86_400;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly ReservationSeriesMapper $series,
		private readonly ParticipantMapper $participants,
		private readonly ReservationMapper $reservations,
		private readonly BookableResourceMapper $resources,
		private readonly ReservationService $reservationService,
		private readonly ITimeFactory $time,
		private readonly IFactory $l10nFactory,
	) {
	}

	/**
	 * The default calendar window around now.
	 *
	 * @return array{int, int} start and end as Unix timestamps
	 */
	public function window(): array {
		$now = $this->time->getTime();
		return [$now - self::PAST_DAYS * self::SECONDS_PER_DAY, $now + self::FUTURE_DAYS * self::SECONDS_PER_DAY];
	}

	/**
	 * Series the user owns or takes part in, limited to occurrences in [from, to).
	 *
	 * @return list<SeriesSnapshot>
	 */
	public function forUser(IUser $user, int $from, int $to): array {
		$seriesIds = array_map(static fn (ReservationSeries $s): int => $s->getId(), $this->series->findByOwner($user->getUID()));
		foreach ($this->participants->findByUser($user->getUID()) as $participant) {
			$seriesIds[] = $participant->getSeriesId();
		}
		$snapshots = [];
		foreach (array_unique($seriesIds) as $seriesId) {
			$snapshot = $this->reservationService->snapshot($seriesId);
			if (in_array($snapshot->series->getReservationStatus(), ReservationStatus::visible(), true)) {
				$snapshots[] = $this->withinWindow($snapshot, $from, $to);
			}
		}
		return array_values(array_filter($snapshots, static fn (SeriesSnapshot $s): bool => $s->reservations !== []));
	}

	/**
	 * Occupancy of a resource in [from, to). Series the viewer may not see in detail are anonymized;
	 * without a viewer every series is anonymized.
	 *
	 * @return list<SeriesSnapshot>
	 */
	public function forResource(?IUser $viewer, int $resourceId, int $from, int $to): array {
		$seriesIds = [];
		foreach ($this->reservations->findBookings([$resourceId], $from, $to, ReservationStatus::visible()) as $booking) {
			$seriesIds[$booking->seriesId] = true;
		}
		$snapshots = [];
		foreach (array_keys($seriesIds) as $seriesId) {
			$snapshot = $this->withinWindow($this->reservationService->snapshot($seriesId), $from, $to);
			$visible = $viewer !== null && $this->reservationService->canSeeDetails($viewer, $snapshot);
			$snapshots[] = $visible ? $snapshot : $this->anonymized($snapshot, $viewer);
		}
		return $snapshots;
	}

	/**
	 * @param list<SeriesSnapshot> $snapshots
	 * @return array<int, string> resource name per id
	 */
	public function resourceNames(array $snapshots): array {
		$ids = [];
		foreach ($snapshots as $snapshot) {
			array_push($ids, ...$snapshot->resourceIds);
		}
		$names = [];
		foreach ($this->resources->findByIds(array_values(array_unique($ids))) as $resource) {
			$names[$resource->getId()] = $resource->getName();
		}
		return $names;
	}

	private function withinWindow(SeriesSnapshot $snapshot, int $from, int $to): SeriesSnapshot {
		$reservations = array_values(array_filter(
			$snapshot->reservations,
			static fn (Reservation $r): bool => $r->getEndsAt() > $from && $r->getStartsAt() < $to,
		));
		return new SeriesSnapshot($snapshot->series, $reservations, $snapshot->resourceIds, $snapshot->participants, $snapshot->accessories, $snapshot->attributes);
	}

	/**
	 * A copy without title, description and people; the stored series is not changed.
	 */
	private function anonymized(SeriesSnapshot $snapshot, ?IUser $viewer): SeriesSnapshot {
		$original = $snapshot->series;
		$copy = new ReservationSeries();
		$copy->setId($original->getId());
		$copy->setReference($original->getReference());
		$copy->setOwnerUid('');
		$l = $this->l10nFactory->get(Application::APP_ID, $this->l10nFactory->getUserLanguage($viewer));
		// Keep in sync with ANONYMOUS_TITLE; the literal lets the translation check find the text.
		$copy->setTitle($l->t('Reserved'));
		$copy->setDescription(null);
		$copy->setReservationStatus($original->getReservationStatus());
		$copy->setUpdatedAt($original->getUpdatedAt());
		return new SeriesSnapshot($copy, $snapshot->reservations, $snapshot->resourceIds, []);
	}
}
