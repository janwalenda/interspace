<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\BackgroundJob\ReleaseUnclaimed;
use OCA\Interspace\Controller\ReservationController;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Domain\CheckIn\CheckInPolicy;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Event\ReservationCheckedOutEvent;
use OCA\Interspace\Event\ReservationEvent;
use OCA\Interspace\Event\ReservationReleasedEvent;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\CheckInService;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ResourceInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CheckInService::class)]
#[CoversClass(ReleaseUnclaimed::class)]
#[CoversClass(ReservationController::class)]
#[CoversClass(ResourceInput::class)]
final class CheckInServiceTest extends DatabaseTestCase {
	/** 2027-01-11 10:00 Europe/Berlin */
	private const START = 1_799_658_000;
	private const END = self::START + 3_600;

	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $bob;
	private static IUser $carol;

	private BookableResource $room;
	private BookableResource $plain;
	private int $now = 0;
	/** @var list<ReservationEvent> */
	private array $events = [];

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$alice = self::$testUsers->user('alice');
		self::$bob = self::$testUsers->user('bob');
		self::$carol = self::$testUsers->user('carol');
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$schedule = Server::get(ScheduleService::class)->create(ScheduleInput::fromArray([
			'name' => 'Office', 'timezone' => 'Europe/Berlin',
			'slots' => array_map(static fn (int $start): array => ['startMinute' => $start, 'endMinute' => $start + 60], range(480, 1020, 60)),
		]));
		$this->room = $this->fixtures->resource($schedule, 'Board room');
		$this->room->setRequiresCheckIn(true);
		$this->room->setAutoReleaseAfter(10);
		Server::get(BookableResourceMapper::class)->update($this->room);
		$this->plain = $this->fixtures->resource($schedule, 'Lab');
		$dispatcher = Server::get(IEventDispatcher::class);
		foreach ([ReservationReleasedEvent::class, ReservationCheckedOutEvent::class] as $class) {
			$dispatcher->addListener($class, function (ReservationEvent $event): void {
				$this->events[] = $event;
			});
		}
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testCheckInWindowAndPeople(): void {
		$id = $this->firstId($this->book($this->room, ['participants' => [self::$bob->getUID()]]));

		$this->assertThrows(ConflictException::class, fn () => $this->service(self::START - 20 * 60)->checkIn(self::$alice, $id));
		$this->assertThrows(ForbiddenException::class, fn () => $this->service(self::START)->checkIn(self::$carol, $id));
		$state = $this->service(self::START - 10 * 60)->state(self::$bob, ...$this->selected($id));
		self::assertTrue($state?->canCheckIn);
		self::assertSame(self::START + 600, $state->releaseAt);

		$checkedIn = $this->service(self::START - 10 * 60)->checkIn(self::$bob, $id);
		self::assertSame(self::START - 600, $checkedIn->reservation->getCheckedInAt());
		$this->assertThrows(ConflictException::class, fn () => $this->service(self::START)->checkIn(self::$alice, $id));
		$after = $this->service(self::START)->state(self::$alice, ...$this->selected($id));
		self::assertNotNull($after);
		self::assertFalse($after->canCheckIn);
		self::assertTrue($after->canCheckOut);
		self::assertNull($after->releaseAt);
	}

	public function testCheckOutFreesTheRest(): void {
		$id = $this->firstId($this->book($this->room, []));
		$this->assertThrows(ConflictException::class, fn () => $this->service(self::START)->checkOut(self::$alice, $id));
		$this->service(self::START)->checkIn(self::$alice, $id);

		$checkedOut = $this->service(self::START + 1_200)->checkOut(self::$alice, $id);

		self::assertSame(self::START + 1_200, $checkedOut->reservation->getCheckedOutAt());
		self::assertSame(self::START + 1_200, $checkedOut->reservation->getEndsAt());
		self::assertInstanceOf(ReservationCheckedOutEvent::class, $this->events[0] ?? null);
		self::assertSame(self::END, $this->events[0]->snapshot->reservations[0]->getEndsAt());
		$this->assertThrows(ConflictException::class, fn () => $this->service(self::START + 1_300)->checkOut(self::$alice, $id));
		// The rest of the hour is free again.
		self::assertSame([], Server::get(ReservationMapper::class)->findBookings([$this->room->getId()], self::START + 1_200, self::END, [ReservationStatus::Approved]));
	}

	public function testUnclaimedReservationsAreReleased(): void {
		$series = $this->book($this->room, ['recurrence' => ['type' => 'daily', 'count' => 2]]);
		$claimed = $this->firstId($this->book($this->room, [], '12:00', '13:00'));
		$this->service(self::START + 2 * 3_600)->checkIn(self::$alice, $claimed);

		self::assertSame(0, $this->service(self::START + 599)->releaseDue());
		self::assertSame(1, $this->service(self::START + 600)->releaseDue());

		self::assertCount(1, Server::get(ReservationService::class)->snapshot($series->series->getId())->reservations);
		self::assertInstanceOf(ReservationReleasedEvent::class, $this->events[0] ?? null);
		self::assertSame('', $this->events[0]->actorUid);
		self::assertSame(0, $this->service(self::START + 2 * 3_600 + 900)->releaseDue());
	}

	public function testOnlyResourcesThatRequireCheckIn(): void {
		$plain = $this->book($this->plain, []);
		$id = $this->firstId($plain);

		self::assertNull($this->service(self::START)->state(self::$alice, ...$this->selected($id)));
		$this->assertThrows(ConflictException::class, fn () => $this->service(self::START)->checkIn(self::$alice, $id));
		$this->assertThrows(NotFoundException::class, fn () => $this->service(self::START)->checkIn(self::$alice, PHP_INT_MAX));

		$this->room->setRequiresApproval(true);
		Server::get(BookableResourceMapper::class)->update($this->room);
		$pending = $this->firstId($this->book($this->room, [], '15:00', '16:00'));
		$this->assertThrows(ConflictException::class, fn () => $this->service(self::START + 5 * 3_600)->checkIn(self::$alice, $pending));
		self::assertFalse($this->service(self::START + 5 * 3_600)->state(self::$alice, ...$this->selected($pending))?->canCheckIn);
	}

	public function testResourceInputNeedsCheckInForAutomaticRelease(): void {
		$this->assertThrows(ValidationException::class, fn () => ResourceInput::fromArray(['scheduleId' => 1, 'name' => 'X', 'autoReleaseAfter' => 10]));
		$input = ResourceInput::fromArray(['scheduleId' => 1, 'name' => 'X', 'requiresCheckIn' => true, 'autoReleaseAfter' => 10]);
		self::assertTrue($input->requiresCheckIn);
		self::assertSame(10, $input->autoReleaseAfter);
	}

	public function testControllerAndJob(): void {
		$id = $this->firstId($this->book($this->room, []));
		$controller = Server::get(ReservationController::class);

		TestUsers::signIn(self::$alice);
		$shown = $controller->show($id)->getData();
		self::assertSame(['checkedInAt' => null, 'checkedOutAt' => null, 'releaseAt' => '2027-01-11T09:10:00+00:00', 'canCheckIn' => false, 'canCheckOut' => false], $shown['checkIn'] ?? null);
		self::assertSame(Http::STATUS_CONFLICT, $controller->checkIn($id)->getStatus());
		self::assertSame(Http::STATUS_CONFLICT, $controller->checkOut($id)->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->checkIn(PHP_INT_MAX)->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->checkOut(PHP_INT_MAX)->getStatus());
		$plain = $controller->show($this->firstId($this->book($this->plain, [], '13:00', '14:00')))->getData();
		self::assertArrayHasKey('checkIn', $plain);
		self::assertNull($plain['checkIn'] ?? null);
		TestUsers::signIn(self::$carol);
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->checkIn($id)->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->checkOut($id)->getStatus());

		$job = Server::get(ReleaseUnclaimed::class);
		$job->setLastRun(0);
		$job->start(Server::get(IJobList::class));
		self::assertSame(ReleaseUnclaimed::INTERVAL, $job->getInterval());
	}

	private function service(int $now): CheckInService {
		$this->now = $now;
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn (): int => $this->now);
		return new CheckInService(
			Server::get(ReservationService::class),
			Server::get(ReservationMapper::class),
			Server::get(BookableResourceMapper::class),
			new CheckInPolicy(),
			Server::get(IEventDispatcher::class),
			$time,
		);
	}

	/**
	 * @return array{\OCA\Interspace\Db\Reservation, SeriesSnapshot}
	 */
	private function selected(int $id): array {
		$selected = Server::get(ReservationService::class)->find($id);
		return [$selected->reservation, $selected->snapshot];
	}

	/**
	 * @param array<string, mixed> $extra
	 */
	private function book(BookableResource $resource, array $extra, string $start = '10:00', string $end = '11:00'): SeriesSnapshot {
		return Server::get(ReservationService::class)->create(self::$alice, ReservationInput::fromArray($extra + [
			'resourceIds' => [$resource->getId()],
			'title' => 'Sync',
			'start' => "2027-01-11T{$start}:00+01:00",
			'end' => "2027-01-11T{$end}:00+01:00",
		]));
	}

	private function firstId(SeriesSnapshot $snapshot): int {
		return ($snapshot->reservations[0] ?? self::fail('No occurrence'))->getId();
	}

	/**
	 * @param class-string<\Throwable> $exception
	 * @param callable(): mixed $call
	 */
	private function assertThrows(string $exception, callable $call): void {
		try {
			$call();
		} catch (\Throwable $e) {
			self::assertInstanceOf($exception, $e);
			return;
		}
		self::fail("Expected {$exception}");
	}
}
