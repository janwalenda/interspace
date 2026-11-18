<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\ChangeScope;
use OCA\Interspace\Domain\Enum\ParticipantRole;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Domain\Validation\Rule\ConflictRule;
use OCA\Interspace\Domain\Validation\Rule\PermissionRule;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCA\Interspace\Event\ReservationCreatedEvent;
use OCA\Interspace\Event\ReservationDeletedEvent;
use OCA\Interspace\Event\ReservationEvent;
use OCA\Interspace\Event\ReservationUpdatedEvent;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\RuleViolationException;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\PermissionInput;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\OccupancyEntry;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ReservationChecker;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ResourceService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ReservationService::class)]
#[CoversClass(ReservationChecker::class)]
final class ReservationServiceTest extends DatabaseTestCase {
	private const TZ = 'Europe/Berlin';
	/** Monday, 2027-01-11 – safely in the future and outside DST. */
	private const DAY = '2027-01-11';

	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $bob;
	private static IUser $facility;
	private static IUser $outsider;

	private ReservationService $service;
	private BookableResource $roomA;
	private BookableResource $roomB;
	private BookableResource $elsewhere;
	/** @var list<ReservationEvent> */
	private array $events = [];
	/** @var callable(Event): void */
	private $listener;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('facility');
		self::$alice = self::$testUsers->user('alice');
		self::$bob = self::$testUsers->user('bob');
		self::$facility = self::$testUsers->user('facility', ['facility']);
		self::$outsider = self::$testUsers->user('outsider');
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->service = Server::get(ReservationService::class);
		$schedules = Server::get(ScheduleService::class);
		$hourly = array_map(static fn (int $start): array => ['startMinute' => $start, 'endMinute' => $start + 60], range(480, 1020, 60));
		$schedule = $schedules->create(ScheduleInput::fromArray(['name' => 'Office', 'timezone' => self::TZ, 'slots' => $hourly]));
		$other = $schedules->create(ScheduleInput::fromArray(['name' => 'Other', 'timezone' => self::TZ, 'slots' => $hourly]));
		$this->roomA = $this->fixtures->resource($schedule, 'Room A');
		$this->roomB = $this->fixtures->resource($schedule, 'Room B');
		$this->elsewhere = $this->fixtures->resource($other, 'Elsewhere');
		Server::get(PermissionService::class)->setAdminGroups(AdminScope::Schedule, $schedule->getId(), [self::$testUsers->groupId('facility')]);

		$this->listener = function (Event $event): void {
			if ($event instanceof ReservationEvent) {
				$this->events[] = $event;
			}
		};
		foreach ([ReservationCreatedEvent::class, ReservationUpdatedEvent::class, ReservationDeletedEvent::class] as $eventClass) {
			Server::get(IEventDispatcher::class)->addListener($eventClass, $this->listener);
		}
	}

	#[\Override]
	protected function tearDown(): void {
		foreach ([ReservationCreatedEvent::class, ReservationUpdatedEvent::class, ReservationDeletedEvent::class] as $eventClass) {
			Server::get(IEventDispatcher::class)->removeListener($eventClass, $this->listener);
		}
		parent::tearDown();
	}

	public function testCreateSingleReservationWithPeople(): void {
		$snapshot = $this->service->create(self::$alice, $this->input([$this->roomA, $this->roomB], '10:00', '11:00', [
			'participants' => [self::$bob->getUID()],
			'guests' => [['email' => 'guest@example.com', 'name' => 'Guest']],
		]));

		self::assertSame(ReservationStatus::Approved, $snapshot->series->getReservationStatus());
		self::assertMatchesRegularExpression('/^[A-Z0-9]{12}$/', $snapshot->series->getReference());
		self::assertSame([$this->roomA->getId(), $this->roomB->getId()], $snapshot->resourceIds);
		self::assertSame(['10:00-11:00'], $this->times($snapshot->reservations));
		self::assertSame([self::$bob->getUID()], array_map(static fn ($p): ?string => $p->getUserId(), $snapshot->participantsWithRole(ParticipantRole::Participant)));
		self::assertSame('guest@example.com', $snapshot->participantsWithRole(ParticipantRole::Guest)[0]->getEmail());

		$loaded = $this->service->snapshot($snapshot->series->getId());
		self::assertSame($snapshot->series->getReference(), $loaded->series->getReference());
		self::assertSame($snapshot->resourceIds, $loaded->resourceIds);
		self::assertCount(2, $loaded->participants);
		self::assertCount(1, $this->events);
		self::assertInstanceOf(ReservationCreatedEvent::class, $this->events[0]);
		self::assertSame(self::$alice->getUID(), $this->events[0]->actorUid);
		self::assertSame($snapshot->series->getId(), $this->events[0]->snapshot->series->getId());
	}

	public function testRecurringReservationKeepsWallClockTimes(): void {
		$snapshot = $this->service->create(self::$alice, $this->input([$this->roomA], '09:00', '10:00', [
			'recurrence' => ['type' => 'weekly', 'weekdays' => [1, 3], 'count' => 4],
		]));

		self::assertSame(['2027-01-11 09:00-10:00', '2027-01-13 09:00-10:00', '2027-01-18 09:00-10:00', '2027-01-20 09:00-10:00'], $this->times($snapshot->reservations, withDate: true));
		self::assertNotNull($snapshot->series->getRecurrence());
	}

	public function testResourcesRequiringApprovalCreatePendingReservationsForNonAdmins(): void {
		$this->roomA->setRequiresApproval(true);
		Server::get(BookableResourceMapper::class)->update($this->roomA);

		self::assertSame(ReservationStatus::Pending, $this->service->create(self::$alice, $this->input([$this->roomA], '10:00', '11:00'))->series->getReservationStatus());
		self::assertSame(ReservationStatus::Approved, $this->service->create(self::$facility, $this->input([$this->roomA], '12:00', '13:00'))->series->getReservationStatus());
	}

	public function testConflictsAreRejectedButTouchingReservationsAreFine(): void {
		$this->service->create(self::$alice, $this->input([$this->roomA], '10:00', '11:00'));
		$this->service->create(self::$bob, $this->input([$this->roomA], '11:00', '12:00'));

		self::assertSame([ConflictRule::CODE], $this->violationCodes(fn () => $this->service->create(self::$bob, $this->input([$this->roomA, $this->roomB], '10:00', '12:00'))));
	}

	public function testUnknownMixedOrInvisibleResourcesAndInvalidPeopleAreRejected(): void {
		self::assertSame([['resourceIds.1', ReservationService::CODE_UNKNOWN_RESOURCE]], $this->validationErrors(fn () => $this->service->create(self::$alice, $this->input([$this->roomA, PHP_INT_MAX], '10:00', '11:00'))));
		self::assertSame([['resourceIds', ReservationService::CODE_MIXED_SCHEDULES]], $this->validationErrors(fn () => $this->service->create(self::$alice, $this->input([$this->roomA, $this->elsewhere], '10:00', '11:00'))));
		self::assertSame(
			[['participants.0', ReservationService::CODE_OWNER_AS_PARTICIPANT], ['invitees.0', ReservationService::CODE_UNKNOWN_USER]],
			$this->validationErrors(fn () => $this->service->create(self::$alice, $this->input([$this->roomA], '10:00', '11:00', ['participants' => [self::$alice->getUID()], 'invitees' => ['nobody-' . bin2hex(random_bytes(3))]]))),
		);

		Server::get(ResourceService::class)->setPermissions($this->roomB->getId(), [new PermissionInput(PrincipalType::User, self::$bob->getUID(), PermissionLevel::View)]);
		self::assertSame([['resourceIds.0', ReservationService::CODE_UNKNOWN_RESOURCE]], $this->validationErrors(fn () => $this->service->create(self::$alice, $this->input([$this->roomB], '10:00', '11:00'))));
		self::assertSame([PermissionRule::CODE], $this->violationCodes(fn () => $this->service->create(self::$bob, $this->input([$this->roomB], '10:00', '11:00'))));
	}

	public function testUpdateAllRebuildsTheSeriesWithoutConflictingWithItself(): void {
		$created = $this->service->create(self::$alice, $this->input([$this->roomA], '09:00', '10:00', ['recurrence' => ['type' => 'daily', 'count' => 3]]));

		$updated = $this->service->update(self::$alice, $created->reservations[1]->getId(), ChangeScope::All, $this->input([$this->roomA], '09:00', '11:00', [
			'title' => 'Longer', 'recurrence' => ['type' => 'daily', 'count' => 2],
		]));

		self::assertSame($created->series->getId(), $updated->series->getId());
		self::assertSame($created->series->getReference(), $updated->series->getReference());
		self::assertSame('Longer', $updated->series->getTitle());
		self::assertSame(['2027-01-11 09:00-11:00', '2027-01-12 09:00-11:00'], $this->times($updated->reservations, withDate: true));
		// Existing occurrences keep their ids; the surplus third one is removed.
		self::assertSame(
			[$created->reservations[0]->getId(), $created->reservations[1]->getId()],
			array_map(static fn (Reservation $r): int => $r->getId(), $updated->reservations),
		);
		self::expectNotFound(fn () => $this->service->find($created->reservations[2]->getId()));
		self::assertInstanceOf(ReservationUpdatedEvent::class, $this->events[1] ?? null);
	}

	public function testUpdateThisDetachesTheOccurrence(): void {
		$created = $this->service->create(self::$alice, $this->input([$this->roomA], '09:00', '10:00', ['recurrence' => ['type' => 'daily', 'count' => 3]]));
		$middle = $created->reservations[1];

		$detached = $this->service->update(self::$alice, $middle->getId(), ChangeScope::This, $this->input([$this->roomA], '14:00', '15:00', [
			'day' => '2027-01-12', 'title' => 'Moved', 'recurrence' => ['type' => 'daily', 'count' => 5],
		]));

		self::assertNotSame($created->series->getId(), $detached->series->getId());
		self::assertNull($detached->series->getRecurrence());
		self::assertSame(['2027-01-12 14:00-15:00'], $this->times($detached->reservations, withDate: true));
		self::assertSame(['2027-01-11 09:00-10:00', '2027-01-13 09:00-10:00'], $this->times($this->service->snapshot($created->series->getId())->reservations, withDate: true));
	}

	public function testUpdateFutureSplitsTheSeries(): void {
		$created = $this->service->create(self::$alice, $this->input([$this->roomA], '09:00', '10:00', ['recurrence' => ['type' => 'daily', 'count' => 4]]));

		$future = $this->service->update(self::$alice, $created->reservations[2]->getId(), ChangeScope::Future, $this->input([$this->roomA], '15:00', '16:00', [
			'day' => '2027-01-13', 'recurrence' => ['type' => 'daily', 'count' => 2],
		]));

		$past = $this->service->snapshot($created->series->getId());
		self::assertSame(['2027-01-11 09:00-10:00', '2027-01-12 09:00-10:00'], $this->times($past->reservations, withDate: true));
		self::assertSame(['type' => 'daily', 'interval' => 1, 'until' => '2027-01-12'], json_decode((string)$past->series->getRecurrence(), true));
		self::assertSame(['2027-01-13 15:00-16:00', '2027-01-14 15:00-16:00'], $this->times($future->reservations, withDate: true));
	}

	public function testUpdateFutureOnTheFirstOccurrenceChangesTheWholeSeries(): void {
		$created = $this->service->create(self::$alice, $this->input([$this->roomA], '09:00', '10:00', ['recurrence' => ['type' => 'daily', 'count' => 2]]));

		$updated = $this->service->update(self::$alice, $created->reservations[0]->getId(), ChangeScope::Future, $this->input([$this->roomA], '10:00', '11:00'));

		self::assertSame($created->series->getId(), $updated->series->getId());
		self::assertSame(['2027-01-11 10:00-11:00'], $this->times($updated->reservations, withDate: true));
	}

	public function testDeleteScopes(): void {
		$series = $this->service->create(self::$alice, $this->input([$this->roomA], '09:00', '10:00', ['recurrence' => ['type' => 'daily', 'count' => 4]]));
		$ids = array_map(static fn (Reservation $r): int => $r->getId(), $series->reservations);

		$this->service->delete(self::$alice, $ids[1], ChangeScope::This);
		self::assertSame(['2027-01-11', '2027-01-13', '2027-01-14'], $this->dates($this->service->snapshot($series->series->getId())->reservations));

		$this->service->delete(self::$alice, $ids[2], ChangeScope::Future);
		$remaining = $this->service->snapshot($series->series->getId());
		self::assertSame(['2027-01-11'], $this->dates($remaining->reservations));
		self::assertSame('2027-01-11', json_decode((string)$remaining->series->getRecurrence(), true)['until'] ?? null);

		$this->service->delete(self::$alice, $ids[0], ChangeScope::This);
		self::expectNotFound(fn () => $this->service->snapshot($series->series->getId()));

		$deletions = array_values(array_filter($this->events, static fn (ReservationEvent $e): bool => $e instanceof ReservationDeletedEvent));
		self::assertSame([[$ids[1]], [$ids[2], $ids[3]], [$ids[0]]], array_map(
			static fn (ReservationEvent $e): array => array_map(static fn (Reservation $r): int => $r->getId(), $e->snapshot->reservations),
			$deletions,
		));
	}

	public function testOnlyOwnersAndResourceAdminsMayChangeReservations(): void {
		$created = $this->service->create(self::$alice, $this->input([$this->roomA], '09:00', '10:00'));
		$id = $created->reservations[0]->getId();

		self::assertFalse($this->service->canManage(self::$outsider, $created));
		self::assertTrue($this->service->canManage(self::$facility, $created));
		self::assertFalse($this->service->canSeeDetails(self::$outsider, $created));
		$this->expectForbidden(fn () => $this->service->update(self::$outsider, $id, ChangeScope::All, $this->input([$this->roomA], '10:00', '11:00')));
		$this->expectForbidden(fn () => $this->service->delete(self::$outsider, $id, ChangeScope::All));

		$this->service->update(self::$facility, $id, ChangeScope::All, $this->input([$this->roomA], '10:00', '11:00'));
		self::assertSame(self::$alice->getUID(), $this->service->snapshot($created->series->getId())->series->getOwnerUid());
		$this->service->delete(self::$facility, $id, ChangeScope::All);
	}

	public function testOccupancyHidesDetailsFromOutsiders(): void {
		$this->service->create(self::$alice, $this->input([$this->roomA, $this->roomB], '09:00', '10:00', ['title' => 'Secret', 'invitees' => [self::$bob->getUID()]]));
		$this->service->create(self::$bob, $this->input([$this->roomB], '12:00', '13:00', ['title' => 'Lunch talk']));
		[$from, $to] = [$this->at(self::DAY, '00:00')->getTimestamp(), $this->at('2027-01-12', '00:00')->getTimestamp()];
		$resources = [$this->roomA->getId(), $this->roomB->getId()];

		$describe = static fn (array $entries): array => array_map(static fn (OccupancyEntry $e): string => ($e->title ?? '-') . ' ' . implode('+', $e->resourceIds) . ($e->canEdit ? ' edit' : ''), $entries);
		$a = $this->roomA->getId();
		$b = $this->roomB->getId();
		self::assertSame(["Secret {$a}+{$b} edit", '- ' . $b], $describe($this->service->occupancy(self::$alice, $resources, $from, $to)));
		self::assertSame(["Secret {$a}+{$b}", "Lunch talk {$b} edit"], $describe($this->service->occupancy(self::$bob, $resources, $from, $to)));
		self::assertSame(["- {$a}+{$b}", "- {$b}"], $describe($this->service->occupancy(self::$outsider, $resources, $from, $to)));
		self::assertSame(["Secret {$a}+{$b} edit", "Lunch talk {$b} edit"], $describe($this->service->occupancy(self::$facility, $resources, $from, $to)));
		self::assertSame(["- {$a}"], $describe($this->service->occupancy(self::$outsider, [$a], $from, $to)));

		$this->validationErrors(fn () => $this->service->occupancy(self::$alice, $resources, $to, $from));
	}

	public function testFindUnknownReservation(): void {
		self::expectNotFound(fn () => $this->service->find(PHP_INT_MAX));
	}

	/**
	 * @param list<BookableResource|int> $resources resources or raw ids
	 * @param array{title?: string, day?: string, recurrence?: array<string, mixed>, participants?: list<string>, invitees?: list<string>, guests?: list<array<string, string>>} $extra
	 */
	private function input(array $resources, string $start, string $end, array $extra = []): ReservationInput {
		$day = $extra['day'] ?? self::DAY;
		unset($extra['day']);
		return ReservationInput::fromArray($extra + [
			'resourceIds' => array_map(static fn (BookableResource|int $r): int => is_int($r) ? $r : $r->getId(), $resources),
			'title' => 'Meeting',
			'start' => $this->at($day, $start)->format(DATE_ATOM),
			'end' => $this->at($day, $end)->format(DATE_ATOM),
		]);
	}

	private function at(string $day, string $time): DateTimeImmutable {
		return new DateTimeImmutable("{$day} {$time}", new DateTimeZone(self::TZ));
	}

	/**
	 * @param list<Reservation> $reservations
	 * @return list<string>
	 */
	private function times(array $reservations, bool $withDate = false): array {
		$tz = new DateTimeZone(self::TZ);
		return array_map(static function (Reservation $r) use ($tz, $withDate): string {
			$start = (new DateTimeImmutable('@' . $r->getStartsAt()))->setTimezone($tz);
			$end = (new DateTimeImmutable('@' . $r->getEndsAt()))->setTimezone($tz);
			return ($withDate ? $start->format('Y-m-d ') : '') . $start->format('H:i') . '-' . $end->format('H:i');
		}, $reservations);
	}

	/**
	 * @param list<Reservation> $reservations
	 * @return list<string>
	 */
	private function dates(array $reservations): array {
		return array_map(static fn (string $t): string => substr($t, 0, 10), $this->times($reservations, withDate: true));
	}

	/**
	 * @param callable(): mixed $call
	 * @return list<string>
	 */
	private function violationCodes(callable $call): array {
		try {
			$call();
		} catch (RuleViolationException $e) {
			return array_values(array_unique(array_map(static fn (RuleViolation $v): string => $v->code, $e->violations)));
		}
		self::fail('Expected a RuleViolationException');
	}

	/**
	 * @param callable(): mixed $call
	 * @return list<array{string, string}>
	 */
	private function validationErrors(callable $call): array {
		try {
			$call();
		} catch (ValidationException $e) {
			return array_map(static fn (ValidationError $error): array => [$error->field, $error->code], $e->errors);
		}
		self::fail('Expected a ValidationException');
	}

	/**
	 * @param callable(): mixed $call
	 */
	private function expectForbidden(callable $call): void {
		try {
			$call();
		} catch (ForbiddenException $e) {
			self::assertNotSame('', $e->getMessage());
			return;
		}
		self::fail('Expected a ForbiddenException');
	}

	/**
	 * @param callable(): mixed $call
	 */
	private static function expectNotFound(callable $call): void {
		try {
			$call();
		} catch (NotFoundException $e) {
			self::assertNotSame('', $e->getMessage());
			return;
		}
		self::fail('Expected a NotFoundException');
	}
}
