<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\Controller\QuotaController;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\QuotaMapper;
use OCA\Interspace\Db\Schedule;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\ChangeScope;
use OCA\Interspace\Domain\Validation\Rule\QuotaRule;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\RuleViolationException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Listener\GroupDeletedListener;
use OCA\Interspace\Service\Input\QuotaInput;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\QuotaService;
use OCA\Interspace\Service\ReservationChecker;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ResourceService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(QuotaService::class)]
#[CoversClass(QuotaController::class)]
#[CoversClass(QuotaMapper::class)]
#[CoversClass(ReservationChecker::class)]
#[CoversClass(GroupDeletedListener::class)]
final class QuotaServiceTest extends DatabaseTestCase {
	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $bob;
	private static IUser $facility;
	private static IUser $admin;

	private QuotaService $quotas;
	private Schedule $office;
	private BookableResource $room;
	private BookableResource $lab;
	private BookableResource $annexRoom;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('staff');
		self::$testUsers->group('facility');
		self::$alice = self::$testUsers->user('alice', ['staff']);
		self::$bob = self::$testUsers->user('bob');
		self::$facility = self::$testUsers->user('facility', ['facility']);
		self::$admin = self::$testUsers->user('admin', ['admin']);
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->quotas = Server::get(QuotaService::class);
		$this->office = $this->schedule('Office');
		$this->room = $this->fixtures->resource($this->office, 'Board room');
		$this->lab = $this->fixtures->resource($this->office, 'Lab');
		$this->annexRoom = $this->fixtures->resource($this->schedule('Annex'), 'Annex room');
		Server::get(PermissionService::class)->setAdminGroups(AdminScope::Schedule, $this->office->getId(), [self::$testUsers->groupId('facility')]);
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testHoursPerDayLimitEachOwner(): void {
		$this->quota(['unit' => 'hours', 'amount' => 2, 'period' => 'day']);

		$this->book(self::$alice, $this->room, '10:00', '11:00');
		$this->book(self::$alice, $this->lab, '11:00', '12:00');
		$this->assertQuotaExceeded(fn () => $this->book(self::$alice, $this->room, '12:00', '13:00'));
		$this->book(self::$alice, $this->room, '12:00', '13:00', '2027-01-12');
		$this->book(self::$bob, $this->room, '14:00', '16:00');
	}

	public function testGroupQuotasOnlyLimitTheirMembers(): void {
		$this->quota(['unit' => 'reservations', 'amount' => 1, 'period' => 'week', 'groupId' => self::$testUsers->groupId('staff')]);

		$this->book(self::$alice, $this->room, '10:00', '11:00');
		$this->assertQuotaExceeded(fn () => $this->book(self::$alice, $this->room, '10:00', '11:00', '2027-01-15'));
		$this->book(self::$alice, $this->room, '10:00', '11:00', '2027-01-18');
		$this->book(self::$bob, $this->room, '11:00', '12:00');
		$this->book(self::$bob, $this->room, '11:00', '12:00', '2027-01-12');
	}

	public function testResourceAndScheduleQuotasCountOnlyTheirBookings(): void {
		$this->quota(['unit' => 'reservations', 'amount' => 1, 'period' => 'day', 'resourceId' => $this->room->getId()]);
		$this->quota(['unit' => 'reservations', 'amount' => 2, 'period' => 'day', 'scheduleId' => $this->office->getId()]);

		$this->book(self::$alice, $this->room, '10:00', '11:00');
		$this->assertQuotaExceeded(fn () => $this->book(self::$alice, $this->room, '11:00', '12:00'));
		$this->book(self::$alice, $this->lab, '11:00', '12:00');
		$this->assertQuotaExceeded(fn () => $this->book(self::$alice, $this->lab, '12:00', '13:00'));
		$this->book(self::$alice, $this->annexRoom, '12:00', '13:00');
	}

	public function testSeriesCountEveryOccurrenceAndChangesDoNotCountThemselves(): void {
		$this->quota(['unit' => 'hours', 'amount' => 3, 'period' => 'week']);

		$this->assertQuotaExceeded(fn () => $this->book(self::$alice, $this->room, '10:00', '11:00', recurrence: ['type' => 'daily', 'count' => 4]));
		$series = $this->book(self::$alice, $this->room, '10:00', '11:00', recurrence: ['type' => 'daily', 'count' => 3]);

		$first = ($series->reservations[0] ?? self::fail('No occurrence'))->getId();
		$changed = Server::get(ReservationService::class)->update(self::$alice, $first, ChangeScope::All, $this->input($this->room, '14:00', '15:00', '2027-01-11', ['type' => 'daily', 'count' => 3]));
		self::assertCount(3, $changed->reservations);
	}

	public function testAdministratorsOfTheResourcesAreExempt(): void {
		$this->quota(['unit' => 'reservations', 'amount' => 1, 'period' => 'day']);

		// Facility administers the office, not the annex: only annex bookings are limited, but office
		// bookings still count towards the quota.
		$this->book(self::$facility, $this->annexRoom, '09:00', '10:00');
		$this->book(self::$facility, $this->room, '10:00', '11:00');
		$this->book(self::$facility, $this->room, '11:00', '12:00');
		$this->assertQuotaExceeded(fn () => $this->book(self::$facility, $this->annexRoom, '12:00', '13:00'));
	}

	public function testQuotasGoWithTheirGroupResourceOrSchedule(): void {
		Server::get(IGroupManager::class)->createGroup('is-quota-temp');
		$byGroup = $this->quota(['unit' => 'hours', 'amount' => 1, 'period' => 'day', 'groupId' => 'is-quota-temp']);
		$byResource = $this->quota(['unit' => 'hours', 'amount' => 1, 'period' => 'day', 'resourceId' => $this->lab->getId()]);
		$emptySchedule = $this->schedule('Empty');
		$bySchedule = $this->quota(['unit' => 'hours', 'amount' => 1, 'period' => 'day', 'scheduleId' => $emptySchedule->getId()]);

		Server::get(IGroupManager::class)->get('is-quota-temp')?->delete();
		Server::get(ResourceService::class)->delete($this->lab->getId());
		Server::get(ScheduleService::class)->delete($emptySchedule->getId());

		foreach ([$byGroup, $byResource, $bySchedule] as $id) {
			$this->assertThrows(NotFoundException::class, fn () => $this->quotas->find($id));
		}
	}

	public function testReferencesAreValidated(): void {
		foreach ([['groupId' => 'no-such-group'], ['resourceId' => PHP_INT_MAX], ['scheduleId' => PHP_INT_MAX]] as $reference) {
			$this->assertThrows(ValidationException::class, fn () => $this->quota(['unit' => 'hours', 'amount' => 1, 'period' => 'day'] + $reference));
		}
		$this->assertThrows(NotFoundException::class, fn () => $this->quotas->update(PHP_INT_MAX, QuotaInput::fromArray(['unit' => 'hours', 'amount' => 1, 'period' => 'day'])));
	}

	public function testController(): void {
		$controller = Server::get(QuotaController::class);

		TestUsers::signIn(self::$alice);
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->index()->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->create('hours', 1, 'day')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->update(1, 'hours', 1, 'day')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->destroy(1)->getStatus());

		TestUsers::signIn(self::$admin);
		$created = $controller->create('hours', 8, 'week', self::$testUsers->groupId('staff'), resourceId: $this->room->getId());
		self::assertSame(Http::STATUS_CREATED, $created->getStatus());
		$data = $created->getData();
		$id = $data['id'] ?? null;
		self::assertIsInt($id);
		self::assertSame(['id' => $id, 'unit' => 'hours', 'amount' => 8, 'period' => 'week', 'groupId' => self::$testUsers->groupId('staff'), 'scheduleId' => null, 'resourceId' => $this->room->getId()], $data);
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->create('hours', 0, 'week')->getStatus());
		self::assertSame('reservations', $controller->update($id, 'reservations', 3, 'month')->getData()['unit'] ?? null);
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->update($id, 'reservations', 3, 'century')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->update(PHP_INT_MAX, 'reservations', 3, 'month')->getStatus());
		self::assertContains($id, array_column($controller->index()->getData(), 'id'));
		self::assertSame(Http::STATUS_NO_CONTENT, $controller->destroy($id)->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->destroy($id)->getStatus());
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function quota(array $data): int {
		return $this->quotas->create(QuotaInput::fromArray($data))->getId();
	}

	private function schedule(string $name): Schedule {
		return Server::get(ScheduleService::class)->create(ScheduleInput::fromArray([
			'name' => $name, 'timezone' => 'Europe/Berlin',
			'slots' => array_map(static fn (int $start): array => ['startMinute' => $start, 'endMinute' => $start + 60], range(480, 1020, 60)),
		]));
	}

	/**
	 * @param array<string, mixed>|null $recurrence
	 */
	private function input(BookableResource $resource, string $start, string $end, string $day, ?array $recurrence = null): ReservationInput {
		return ReservationInput::fromArray([
			'resourceIds' => [$resource->getId()],
			'title' => 'Sync',
			'start' => "{$day}T{$start}:00+01:00",
			'end' => "{$day}T{$end}:00+01:00",
			'recurrence' => $recurrence,
		]);
	}

	/**
	 * @param array<string, mixed>|null $recurrence
	 */
	private function book(IUser $owner, BookableResource $resource, string $start, string $end, string $day = '2027-01-11', ?array $recurrence = null): SeriesSnapshot {
		return Server::get(ReservationService::class)->create($owner, $this->input($resource, $start, $end, $day, $recurrence));
	}

	/**
	 * @param callable(): mixed $call
	 */
	private function assertQuotaExceeded(callable $call): void {
		try {
			$call();
		} catch (RuleViolationException $e) {
			self::assertSame([QuotaRule::CODE], array_map(static fn ($v): string => $v->code, $e->violations));
			return;
		}
		self::fail('Expected the quota to be exceeded');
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
