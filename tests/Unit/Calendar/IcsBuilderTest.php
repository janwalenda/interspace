<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Calendar;

use DateTimeImmutable;
use OCA\Interspace\Calendar\IcsBuilder;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Db\ReservationSeries;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Service\SeriesSnapshot;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Property;
use Sabre\VObject\Reader;

#[CoversClass(IcsBuilder::class)]
#[UsesClass(SeriesSnapshot::class)]
#[UsesClass(Reservation::class)]
#[UsesClass(ReservationSeries::class)]
#[UsesClass(ReservationStatus::class)]
final class IcsBuilderTest extends TestCase {
	private IcsBuilder $builder;

	#[\Override]
	protected function setUp(): void {
		$time = $this->createStub(ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-11-19T12:00:00+00:00'));
		$this->builder = new IcsBuilder($time);
	}

	public function testEveryOccurrenceBecomesAnEventWithStableUid(): void {
		$calendar = $this->parse($this->builder->build([$this->snapshot(ReservationStatus::Approved, 'Agenda')], [5 => 'Room A', 6 => 'Room B'], calendarName: 'My bookings'));

		self::assertSame('PUBLISH', self::value($calendar, 'METHOD'));
		self::assertSame('My bookings', self::value($calendar, 'X-WR-CALNAME'));
		$events = self::events($calendar);
		self::assertCount(2, $events);
		$first = $events[0] ?? self::fail('First event missing');
		$second = $events[1] ?? self::fail('Second event missing');
		self::assertSame('REF123-10@interspace', self::value($first, 'UID'));
		self::assertSame('20270111T090000Z', self::value($first, 'DTSTART'));
		self::assertSame('20270111T100000Z', self::value($first, 'DTEND'));
		self::assertSame('Sync', self::value($first, 'SUMMARY'));
		self::assertSame('Room A, Room B', self::value($first, 'LOCATION'));
		self::assertSame('Agenda', self::value($first, 'DESCRIPTION'));
		self::assertSame('CONFIRMED', self::value($first, 'STATUS'));
		self::assertSame('20261119T120000Z', self::value($first, 'DTSTAMP'));
		self::assertSame('REF123-11@interspace', self::value($second, 'UID'));
	}

	public function testStatusAndCancellation(): void {
		$pending = self::events($this->parse($this->builder->build([$this->snapshot(ReservationStatus::Pending, null)], [])))[0];
		self::assertSame('TENTATIVE', self::value($pending, 'STATUS'));
		self::assertNull(self::value($pending, 'LOCATION'));
		self::assertNull(self::value($pending, 'DESCRIPTION'));

		$cancelled = $this->parse($this->builder->build([$this->snapshot(ReservationStatus::Approved, null)], [], IcsBuilder::METHOD_CANCEL));
		self::assertSame('CANCEL', self::value($cancelled, 'METHOD'));
		self::assertSame('CANCELLED', self::value(self::events($cancelled)[0], 'STATUS'));

		$rejected = self::events($this->parse($this->builder->build([$this->snapshot(ReservationStatus::Rejected, null)], [])))[0];
		self::assertSame('CANCELLED', self::value($rejected, 'STATUS'));
	}

	public function testEmptyCalendarOnlyLacksTheMandatoryComponent(): void {
		$calendar = Reader::read($this->builder->build([], []));
		self::assertInstanceOf(VCalendar::class, $calendar);

		// RFC 5545 requires at least one component; feeds without reservations are still served
		// empty because calendar clients accept them. No other rule may be violated.
		self::assertSame(
			['An iCalendar object must have at least 1 component.'],
			array_map(static fn (array $warning): string => (string)$warning['message'], $calendar->validate()),
		);
		self::assertSame([], self::events($calendar));
	}

	/**
	 * @return list<Component>
	 */
	private static function events(VCalendar $calendar): array {
		return array_values(array_filter($calendar->select('VEVENT'), static fn (mixed $node): bool => $node instanceof Component));
	}

	private static function value(Component $component, string $name): ?string {
		$properties = array_values(array_filter($component->select($name), static fn (mixed $node): bool => $node instanceof Property));
		$first = $properties[0] ?? null;
		return $first instanceof Property ? (string)$first : null;
	}

	private function snapshot(ReservationStatus $status, ?string $description): SeriesSnapshot {
		$series = ReservationSeries::fromRow(['id' => '2', 'reference' => 'REF123', 'owner_uid' => 'alice', 'title' => 'Sync', 'description' => $description, 'status' => (string)$status->value, 'updated_at' => '5']);
		return new SeriesSnapshot($series, [
			Reservation::fromRow(['id' => '10', 'series_id' => '2', 'starts_at' => '1799658000', 'ends_at' => '1799661600']),
			Reservation::fromRow(['id' => '11', 'series_id' => '2', 'starts_at' => '1799744400', 'ends_at' => '1799748000']),
		], [5, 6], []);
	}

	private function parse(string $ics): VCalendar {
		$calendar = Reader::read($ics);
		self::assertInstanceOf(VCalendar::class, $calendar);
		self::assertSame([], $calendar->validate());
		return $calendar;
	}
}
