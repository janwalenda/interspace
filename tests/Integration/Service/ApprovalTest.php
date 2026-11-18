<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\Controller\ReservationController;
use OCA\Interspace\Controller\SettingsController;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Event\ReservationApprovedEvent;
use OCA\Interspace\Event\ReservationEvent;
use OCA\Interspace\Event\ReservationRejectedEvent;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\RuleViolationException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCA\Interspace\Service\SettingsService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Http;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ReservationService::class)]
#[CoversClass(SettingsService::class)]
#[CoversClass(ReservationController::class)]
#[CoversClass(SettingsController::class)]
final class ApprovalTest extends DatabaseTestCase {
	private const START = '2027-01-11T10:00:00+01:00';
	private const END = '2027-01-11T11:00:00+01:00';

	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $facility;
	private static IUser $outsider;
	private static IUser $appAdmin;

	private ReservationService $service;
	private BookableResource $room;
	/** @var list<ReservationEvent> */
	private array $events = [];
	/** @var callable(Event): void */
	private $listener;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('facility');
		self::$alice = self::$testUsers->user('alice');
		self::$facility = self::$testUsers->user('facility', ['facility']);
		self::$outsider = self::$testUsers->user('outsider');
		self::$appAdmin = self::$testUsers->user('admin', ['admin']);
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->service = Server::get(ReservationService::class);
		$schedule = Server::get(ScheduleService::class)->create(ScheduleInput::fromArray([
			'name' => 'Office', 'timezone' => 'Europe/Berlin',
			'slots' => array_map(static fn (int $start): array => ['startMinute' => $start, 'endMinute' => $start + 60], range(480, 1020, 60)),
		]));
		$this->room = $this->fixtures->resource($schedule, 'Board room');
		$this->room->setRequiresApproval(true);
		Server::get(BookableResourceMapper::class)->update($this->room);
		Server::get(PermissionService::class)->setAdminGroups(AdminScope::Resource, $this->room->getId(), [self::$testUsers->groupId('facility')]);

		$this->listener = function (Event $event): void {
			if ($event instanceof ReservationEvent) {
				$this->events[] = $event;
			}
		};
		foreach ([ReservationApprovedEvent::class, ReservationRejectedEvent::class] as $eventClass) {
			Server::get(IEventDispatcher::class)->addListener($eventClass, $this->listener);
		}
	}

	#[\Override]
	protected function tearDown(): void {
		foreach ([ReservationApprovedEvent::class, ReservationRejectedEvent::class] as $eventClass) {
			Server::get(IEventDispatcher::class)->removeListener($eventClass, $this->listener);
		}
		// App config is cached in memory; restore it explicitly instead of relying on the rollback.
		Server::get(SettingsService::class)->setPendingBlocksSlots(SettingsService::DEFAULT_PENDING_BLOCKS_SLOTS);
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testAdministratorsApprovePendingRequests(): void {
		$request = $this->book(self::$alice);
		self::assertSame(ReservationStatus::Pending, $request->series->getReservationStatus());

		self::assertSame([$request->series->getId()], $this->pendingIds(self::$facility));
		self::assertSame([], $this->pendingIds(self::$outsider));
		self::assertTrue($this->service->canDecide(self::$facility, $request));
		self::assertFalse($this->service->canDecide(self::$alice, $request));

		$this->assertThrows(ForbiddenException::class, fn () => $this->service->approve(self::$alice, $this->firstId($request)));
		$approved = $this->service->approve(self::$facility, $this->firstId($request));
		self::assertSame(ReservationStatus::Approved, $approved->series->getReservationStatus());
		self::assertSame(ReservationStatus::Approved, $this->service->snapshot($request->series->getId())->series->getReservationStatus());
		self::assertSame([], $this->pendingIds(self::$facility));
		self::assertInstanceOf(ReservationApprovedEvent::class, $this->events[0] ?? null);

		$this->assertThrows(ConflictException::class, fn () => $this->service->approve(self::$facility, $this->firstId($request)));
		$this->assertThrows(ConflictException::class, fn () => $this->service->reject(self::$facility, $this->firstId($request), null));
	}

	public function testRejectionCarriesTheReason(): void {
		$request = $this->book(self::$alice);

		$this->assertThrows(ValidationException::class, fn () => $this->service->reject(self::$facility, $this->firstId($request), str_repeat('x', ReservationService::MAX_REASON_LENGTH + 1)));
		$rejected = $this->service->reject(self::$facility, $this->firstId($request), ' Board meeting ');

		self::assertSame(ReservationStatus::Rejected, $rejected->series->getReservationStatus());
		$event = $this->events[0] ?? null;
		self::assertInstanceOf(ReservationRejectedEvent::class, $event);
		self::assertSame('Board meeting', $event->reason);
		self::assertSame(self::$facility->getUID(), $event->actorUid);
		// Rejected reservations free their time.
		self::assertSame(ReservationStatus::Pending, $this->book(self::$alice)->series->getReservationStatus());
	}

	public function testPendingRequestsBlockTheirTimeUnlessConfiguredOtherwise(): void {
		$this->book(self::$alice);
		$this->assertThrows(RuleViolationException::class, fn () => $this->book(self::$outsider));

		Server::get(SettingsService::class)->setPendingBlocksSlots(false);
		self::assertSame(ReservationStatus::Pending, $this->book(self::$outsider)->series->getReservationStatus());
		// Approved reservations still block; the administrator's own booking is approved right away.
		$approved = $this->book(self::$facility, '2027-01-12T10:00:00+01:00', '2027-01-12T11:00:00+01:00');
		self::assertSame(ReservationStatus::Approved, $approved->series->getReservationStatus());
		$this->assertThrows(RuleViolationException::class, fn () => $this->book(self::$alice, '2027-01-12T10:00:00+01:00', '2027-01-12T11:00:00+01:00'));
	}

	public function testControllers(): void {
		$controller = Server::get(ReservationController::class);
		$id = $this->firstId($this->book(self::$alice));

		TestUsers::signIn(self::$facility);
		$pending = $controller->pending();
		self::assertSame(Http::STATUS_OK, $pending->getStatus());
		self::assertSame([$id], array_column($pending->getData(), 'id'));
		self::assertSame(Http::STATUS_OK, $controller->reject($id, 'No')->getStatus());
		self::assertSame(Http::STATUS_CONFLICT, $controller->approve($id)->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->approve(PHP_INT_MAX)->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->reject($id, str_repeat('x', ReservationService::MAX_REASON_LENGTH + 1))->getStatus());

		$other = $this->firstId($this->book(self::$alice));
		TestUsers::signIn(self::$alice);
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->approve($other)->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->reject($other)->getStatus());
		TestUsers::signIn(self::$facility);
		$approved = $controller->approve($other);
		self::assertSame(Http::STATUS_OK, $approved->getStatus());
		self::assertSame('approved', $approved->getData()['status'] ?? null);

		$settings = Server::get(SettingsController::class);
		self::assertSame(Http::STATUS_FORBIDDEN, $settings->show()->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $settings->update(false)->getStatus());
		TestUsers::signIn(self::$appAdmin);
		self::assertSame(['pendingBlocksSlots' => true], $settings->show()->getData());
		self::assertSame(['pendingBlocksSlots' => false], $settings->update(false)->getData());
		TestUsers::signIn(null);
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->pending()->getStatus());
	}

	private function book(IUser $user, string $start = self::START, string $end = self::END): SeriesSnapshot {
		return $this->service->create($user, ReservationInput::fromArray([
			'resourceIds' => [$this->room->getId()], 'title' => 'Board', 'start' => $start, 'end' => $end,
		]));
	}

	private function firstId(SeriesSnapshot $snapshot): int {
		$first = $snapshot->reservations[0] ?? null;
		self::assertNotNull($first);
		return $first->getId();
	}

	/**
	 * @return list<int>
	 */
	private function pendingIds(IUser $user): array {
		return array_map(static fn (SeriesSnapshot $s): int => $s->series->getId(), $this->service->pendingFor($user));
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
