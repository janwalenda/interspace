<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Service\SeriesSnapshot;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Builds iCalendar (RFC 5545) data for reservations.
 *
 * Every occurrence becomes a VEVENT of its own with a stable UID, which keeps detached and split
 * series and custom dates exact without translating recurrence rules into RRULE.
 */
final class IcsBuilder {
	public const METHOD_PUBLISH = 'PUBLISH';
	public const METHOD_CANCEL = 'CANCEL';
	public const CONTENT_TYPE = 'text/calendar';
	private const PRODUCT_ID = '-//Interspace//Nextcloud resource booking//EN';
	private const UID_DOMAIN = 'interspace';

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly ITimeFactory $time,
	) {
	}

	/**
	 * @param list<SeriesSnapshot> $series
	 * @param array<int, string> $resourceNames resource name per id, used as location
	 * @param string $method METHOD_PUBLISH, or METHOD_CANCEL for cancelled occurrences
	 * @param string|null $calendarName name shown by subscribing clients
	 */
	public function build(array $series, array $resourceNames, string $method = self::METHOD_PUBLISH, ?string $calendarName = null): string {
		return $this->calendar($series, $resourceNames, $method, $calendarName)->serialize();
	}

	/**
	 * The VEVENTs of the occurrences, for Nextcloud's calendar integration.
	 *
	 * @param list<SeriesSnapshot> $series
	 * @param array<int, string> $resourceNames
	 * @return list<AppCalendarEvent>
	 */
	public function events(array $series, array $resourceNames): array {
		return array_values(array_filter(
			$this->calendar($series, $resourceNames, self::METHOD_PUBLISH, null)->select('VEVENT'),
			static fn (mixed $node): bool => $node instanceof AppCalendarEvent,
		));
	}

	/**
	 * @param list<SeriesSnapshot> $series
	 * @param array<int, string> $resourceNames
	 */
	private function calendar(array $series, array $resourceNames, string $method, ?string $calendarName): InterspaceVCalendar {
		$calendar = new InterspaceVCalendar(['PRODID' => self::PRODUCT_ID, 'METHOD' => $method]);
		if ($calendarName !== null) {
			$calendar->add('X-WR-CALNAME', $calendarName);
		}
		$stamp = $this->time->now()->setTimezone(new DateTimeZone('UTC'));
		foreach ($series as $snapshot) {
			foreach ($snapshot->reservations as $reservation) {
				$calendar->add('VEVENT', $this->event($snapshot, $reservation, $resourceNames, $method, $stamp));
			}
		}
		return $calendar;
	}

	/**
	 * @param array<int, string> $resourceNames
	 * @return array<string, mixed>
	 */
	private function event(SeriesSnapshot $snapshot, Reservation $reservation, array $resourceNames, string $method, DateTimeImmutable $stamp): array {
		$series = $snapshot->series;
		$utc = new DateTimeZone('UTC');
		$location = implode(', ', array_values(array_filter(array_map(
			static fn (int $id): ?string => $resourceNames[$id] ?? null,
			$snapshot->resourceIds,
		))));
		$event = [
			'UID' => sprintf('%s-%d@%s', $series->getReference(), $reservation->getId(), self::UID_DOMAIN),
			'DTSTAMP' => $stamp,
			'DTSTART' => (new DateTimeImmutable('@' . $reservation->getStartsAt()))->setTimezone($utc),
			'DTEND' => (new DateTimeImmutable('@' . $reservation->getEndsAt()))->setTimezone($utc),
			'SUMMARY' => $series->getTitle(),
			'SEQUENCE' => $series->getUpdatedAt(),
			'STATUS' => $method === self::METHOD_CANCEL ? 'CANCELLED' : $this->status($series->getReservationStatus()),
		];
		if ($location !== '') {
			$event['LOCATION'] = $location;
		}
		$description = $series->getDescription();
		if ($description !== null) {
			$event['DESCRIPTION'] = $description;
		}
		return $event;
	}

	private function status(ReservationStatus $status): string {
		return match ($status) {
			ReservationStatus::Approved => 'CONFIRMED',
			ReservationStatus::Pending => 'TENTATIVE',
			ReservationStatus::Rejected, ReservationStatus::Cancelled => 'CANCELLED',
		};
	}
}
