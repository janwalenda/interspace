<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Db;

use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Db\ResourceBooking;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\Fixtures;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(ReservationMapper::class)]
#[CoversClass(ResourceBooking::class)]
final class ReservationMapperTest extends DatabaseTestCase {
	private const HOUR = 3600;
	/** Existing booking from 10:00 to 11:00 (relative to Fixtures::NOW). */
	private const BOOKED_START = Fixtures::NOW + 10 * self::HOUR;
	private const BOOKED_END = Fixtures::NOW + 11 * self::HOUR;

	private ReservationMapper $mapper;
	private BookableResource $room;
	private BookableResource $otherRoom;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->mapper = Server::get(ReservationMapper::class);
		$schedule = $this->fixtures->schedule();
		$this->room = $this->fixtures->resource($schedule, 'Room A');
		$this->otherRoom = $this->fixtures->resource($schedule, 'Room B');
	}

	/**
	 * @return iterable<string, array{int, int, bool}>
	 */
	public static function intervalProvider(): iterable {
		yield 'identical' => [self::BOOKED_START, self::BOOKED_END, true];
		yield 'inside' => [self::BOOKED_START + 900, self::BOOKED_END - 900, true];
		yield 'enclosing' => [self::BOOKED_START - self::HOUR, self::BOOKED_END + self::HOUR, true];
		yield 'overlaps start' => [self::BOOKED_START - 900, self::BOOKED_START + 900, true];
		yield 'overlaps end' => [self::BOOKED_END - 900, self::BOOKED_END + 900, true];
		yield 'touches start' => [self::BOOKED_START - self::HOUR, self::BOOKED_START, false];
		yield 'touches end' => [self::BOOKED_END, self::BOOKED_END + self::HOUR, false];
		yield 'before' => [self::BOOKED_START - 2 * self::HOUR, self::BOOKED_START - self::HOUR, false];
		yield 'after' => [self::BOOKED_END + self::HOUR, self::BOOKED_END + 2 * self::HOUR, false];
	}

	#[DataProvider('intervalProvider')]
	public function testFindBookingsUsesHalfOpenIntervals(int $start, int $end, bool $expectOverlap): void {
		$series = $this->fixtures->series([$this->room], [[self::BOOKED_START, self::BOOKED_END]]);

		$bookings = $this->mapper->findBookings([$this->room->getId()], $start, $end, ReservationStatus::blocking());

		if (!$expectOverlap) {
			self::assertSame([], $bookings);
			return;
		}
		self::assertCount(1, $bookings);
		$booking = $bookings[0];
		self::assertSame($this->room->getId(), $booking->resourceId);
		self::assertSame($series->getId(), $booking->seriesId);
		self::assertSame(self::BOOKED_START, $booking->startsAt);
		self::assertSame(self::BOOKED_END, $booking->endsAt);
		self::assertSame(ReservationStatus::Approved, $booking->status);
	}

	public function testFindBookingsOnlyReturnsRequestedStatuses(): void {
		$this->fixtures->series([$this->room], [[self::BOOKED_START, self::BOOKED_END]], ReservationStatus::Cancelled);
		$pending = $this->fixtures->series([$this->room], [[self::BOOKED_START, self::BOOKED_END]], ReservationStatus::Pending);

		$bookings = $this->mapper->findBookings([$this->room->getId()], self::BOOKED_START, self::BOOKED_END, ReservationStatus::blocking());

		self::assertSame([$pending->getId()], array_map(static fn (ResourceBooking $b): int => $b->seriesId, $bookings));
		self::assertSame(ReservationStatus::Pending, $bookings[0]->status);
	}

	public function testFindBookingsCanExcludeTheSeriesBeingEdited(): void {
		$edited = $this->fixtures->series([$this->room], [[self::BOOKED_START, self::BOOKED_END]]);

		self::assertSame([], $this->mapper->findBookings([$this->room->getId()], self::BOOKED_START, self::BOOKED_END, ReservationStatus::blocking(), $edited->getId()));
	}

	public function testFindBookingsReturnsOneEntryPerBookedResource(): void {
		$this->fixtures->series([$this->room, $this->otherRoom], [[self::BOOKED_START, self::BOOKED_END]]);

		$bookings = $this->mapper->findBookings([$this->room->getId(), $this->otherRoom->getId()], self::BOOKED_START, self::BOOKED_END, ReservationStatus::blocking());

		self::assertSame(
			[$this->room->getId(), $this->otherRoom->getId()],
			array_map(static fn (ResourceBooking $b): int => $b->resourceId, $bookings),
		);
	}

	public function testFindBookingsIgnoresOtherResources(): void {
		$this->fixtures->series([$this->otherRoom], [[self::BOOKED_START, self::BOOKED_END]]);

		self::assertSame([], $this->mapper->findBookings([$this->room->getId()], self::BOOKED_START, self::BOOKED_END, ReservationStatus::blocking()));
	}

	public function testFindBookingsOrdersByStartTime(): void {
		$this->fixtures->series([$this->room], [
			[self::BOOKED_START + 2 * self::HOUR, self::BOOKED_END + 2 * self::HOUR],
			[self::BOOKED_START, self::BOOKED_END],
		]);

		$bookings = $this->mapper->findBookings([$this->room->getId()], Fixtures::NOW, Fixtures::NOW + 24 * self::HOUR, ReservationStatus::blocking());

		self::assertSame([self::BOOKED_START, self::BOOKED_START + 2 * self::HOUR], array_map(static fn (ResourceBooking $b): int => $b->startsAt, $bookings));
	}

	/**
	 * @return iterable<string, array{list<int>|null, int, int, list<ReservationStatus>}>
	 */
	public static function emptyQueryProvider(): iterable {
		yield 'no resources' => [[], self::BOOKED_START, self::BOOKED_END, ReservationStatus::blocking()];
		yield 'no statuses' => [null, self::BOOKED_START, self::BOOKED_END, []];
		yield 'empty interval' => [null, self::BOOKED_START, self::BOOKED_START, ReservationStatus::blocking()];
		yield 'reversed interval' => [null, self::BOOKED_END, self::BOOKED_START, ReservationStatus::blocking()];
	}

	/**
	 * @param list<int>|null $resourceIds null means "the booked room"
	 * @param list<ReservationStatus> $statuses
	 */
	#[DataProvider('emptyQueryProvider')]
	public function testFindBookingsReturnsNothingForEmptyQueries(?array $resourceIds, int $start, int $end, array $statuses): void {
		$this->fixtures->series([$this->room], [[self::BOOKED_START, self::BOOKED_END]]);

		self::assertSame([], $this->mapper->findBookings($resourceIds ?? [$this->room->getId()], $start, $end, $statuses));
	}

	public function testFindAndDeleteBySeries(): void {
		$series = $this->fixtures->series([$this->room], [
			[self::BOOKED_START + self::HOUR, self::BOOKED_END + self::HOUR],
			[self::BOOKED_START, self::BOOKED_END],
		]);
		$untouched = $this->fixtures->series([$this->room], [[self::BOOKED_START, self::BOOKED_END]]);

		$reservations = $this->mapper->findBySeries($series->getId());
		self::assertSame([self::BOOKED_START, self::BOOKED_START + self::HOUR], array_map(static fn ($r): int => $r->getStartsAt(), $reservations));
		self::assertSame($series->getId(), $this->mapper->findById($reservations[0]->getId())->getSeriesId());

		self::assertSame(2, $this->mapper->deleteBySeries($series->getId()));
		self::assertSame([], $this->mapper->findBySeries($series->getId()));
		self::assertCount(1, $this->mapper->findBySeries($untouched->getId()));
	}
}
