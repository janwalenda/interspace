<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Notification;

use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\ReservationSeriesMapper;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\ChangeScope;
use OCA\Interspace\Event\ReservationApprovedEvent;
use OCA\Interspace\Event\ReservationCreatedEvent;
use OCA\Interspace\Event\ReservationDeletedEvent;
use OCA\Interspace\Event\ReservationRejectedEvent;
use OCA\Interspace\Event\ReservationReleasedEvent;
use OCA\Interspace\Event\ReservationUpdatedEvent;
use OCA\Interspace\Listener\ReservationNotificationListener;
use OCA\Interspace\Notification\NotificationSubject;
use OCA\Interspace\Notification\ReservationNotifications;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(ReservationNotifications::class)]
#[CoversClass(ReservationNotificationListener::class)]
#[UsesClass(NotificationSubject::class)]
final class ReservationNotificationsTest extends DatabaseTestCase {
	private const START = '2027-01-11T10:00:00+01:00';
	private const END = '2027-01-11T11:00:00+01:00';

	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $bob;
	private static IUser $carol;
	private static IUser $facility;

	private ReservationService $service;
	private BookableResource $room;
	private BookableResource $desk;
	private ReservationNotifications $notifications;
	/** @var list<array{user: string, subject: string, parameters: array<array-key, mixed>, object: string}> */
	private array $sent = [];
	/** @var list<array{user: string, subject: string, object: string}> */
	private array $dismissed = [];
	private bool $failing = false;
	/** @var list<string> */
	private array $errors = [];

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('facility');
		self::$alice = self::$testUsers->user('alice');
		self::$bob = self::$testUsers->user('bob');
		self::$carol = self::$testUsers->user('carol');
		self::$facility = self::$testUsers->user('facility', ['facility']);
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
		$this->desk = $this->fixtures->resource($schedule, 'Desk');
		Server::get(PermissionService::class)->setAdmins(AdminScope::Schedule, $schedule->getId(), [self::$testUsers->groupId('facility')]);

		$this->notifications = new ReservationNotifications(
			$this->manager(),
			Server::get(ITimeFactory::class),
			Server::get(BookableResourceMapper::class),
			Server::get(ReservationSeriesMapper::class),
			Server::get(PermissionService::class),
			$this->logger(),
		);
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testCreationInvitesPeopleAndAsksTheAdministrators(): void {
		$snapshot = $this->book(self::$alice, [$this->room], participants: [self::$bob], invitees: [self::$carol]);

		$this->notifications->created($snapshot, self::$alice->getUID());

		$object = (string)$snapshot->series->getId();
		$parameters = ['title' => 'Board', 'actor' => self::$alice->getUID()];
		self::assertEqualsCanonicalizing([
			['user' => self::$bob->getUID(), 'subject' => 'invitation', 'parameters' => $parameters, 'object' => $object],
			['user' => self::$carol->getUID(), 'subject' => 'invitation', 'parameters' => $parameters, 'object' => $object],
			['user' => self::$facility->getUID(), 'subject' => 'approval_request', 'parameters' => $parameters, 'object' => $object],
		], $this->sent);
		self::assertSame([], $this->dismissed);
	}

	public function testNobodyIsNotifiedAboutTheirOwnAction(): void {
		$snapshot = $this->book(self::$alice, [$this->room], participants: [self::$facility]);

		// Made by an administrator who also takes part: neither an invitation nor an approval request for them.
		$this->notifications->created($snapshot, self::$facility->getUID());

		self::assertSame([], $this->sent);
	}

	public function testResourcesWithoutApprovalNeedNoRequest(): void {
		$snapshot = $this->book(self::$alice, [$this->desk]);

		$this->notifications->created($snapshot, self::$alice->getUID());
		$this->notifications->updated($snapshot, self::$alice->getUID());

		self::assertSame([], $this->sent);
		// An update always clears old requests, e.g. after approval was switched off.
		self::assertSame([['user' => '', 'subject' => 'approval_request', 'object' => (string)$snapshot->series->getId()]], $this->dismissed);
	}

	public function testAnUpdateRenewsPendingRequests(): void {
		$snapshot = $this->book(self::$alice, [$this->room]);

		$this->notifications->updated($snapshot, self::$alice->getUID());

		$object = (string)$snapshot->series->getId();
		self::assertSame([['user' => '', 'subject' => 'approval_request', 'object' => $object]], $this->dismissed);
		self::assertSame([['user' => self::$facility->getUID(), 'subject' => 'approval_request', 'parameters' => ['title' => 'Board', 'actor' => self::$alice->getUID()], 'object' => $object]], $this->sent);
	}

	public function testApprovalClearsTheRequestsAndTellsTheOwner(): void {
		$snapshot = $this->book(self::$alice, [$this->room]);
		$approved = $this->service->approve(self::$facility, $this->firstId($snapshot));

		$this->notifications->approved($approved, self::$facility->getUID());

		$object = (string)$snapshot->series->getId();
		self::assertSame([['user' => '', 'subject' => 'approval_request', 'object' => $object]], $this->dismissed);
		self::assertSame([['user' => self::$alice->getUID(), 'subject' => 'approved', 'parameters' => ['title' => 'Board', 'actor' => self::$facility->getUID()], 'object' => $object]], $this->sent);
	}

	public function testRejectionTellsTheOwnerWhy(): void {
		$snapshot = $this->book(self::$alice, [$this->room]);

		$this->notifications->rejected($snapshot, self::$facility->getUID(), 'Board meeting');

		self::assertSame([['user' => self::$alice->getUID(), 'subject' => 'rejected', 'parameters' => ['title' => 'Board', 'actor' => self::$facility->getUID(), 'reason' => 'Board meeting'], 'object' => (string)$snapshot->series->getId()]], $this->sent);
		self::assertCount(1, $this->dismissed);
	}

	public function testOwnersDecidingThemselvesAreNotNotified(): void {
		$snapshot = $this->book(self::$facility, [$this->room]);

		$this->notifications->approved($snapshot, self::$facility->getUID());

		self::assertSame([], $this->sent);
		self::assertCount(1, $this->dismissed);
	}

	public function testDeletingTheWholeSeriesRemovesAllItsNotifications(): void {
		$snapshot = $this->book(self::$alice, [$this->room]);

		$this->notifications->deleted($snapshot);
		self::assertCount(0, $this->dismissed, 'The series still exists, e.g. after deleting one occurrence');

		$this->service->delete(self::$alice, $this->firstId($snapshot), ChangeScope::All);
		$this->notifications->deleted($snapshot);
		self::assertSame([['user' => '', 'subject' => '', 'object' => (string)$snapshot->series->getId()]], $this->dismissed);
	}

	public function testFailuresAreLoggedAndDoNotInterruptTheBooking(): void {
		$snapshot = $this->book(self::$alice, [$this->room], participants: [self::$bob]);
		$this->failing = true;

		$this->notifications->created($snapshot, self::$alice->getUID());
		$this->notifications->approved($snapshot, self::$facility->getUID());

		self::assertSame(['Could not send Interspace notification', 'Could not send Interspace notification'], $this->errors);
	}

	public function testTheListenerPassesEachEventOn(): void {
		$snapshot = $this->book(self::$alice, [$this->room], participants: [self::$bob]);
		$listener = new ReservationNotificationListener($this->notifications);
		$alice = self::$alice->getUID();
		$facility = self::$facility->getUID();

		$listener->handle(new ReservationCreatedEvent($snapshot, $alice));
		$listener->handle(new ReservationUpdatedEvent($snapshot, $alice));
		$listener->handle(new ReservationApprovedEvent($snapshot, $facility));
		$listener->handle(new ReservationRejectedEvent($snapshot, $facility, 'No'));
		$listener->handle(new ReservationDeletedEvent($snapshot, $alice));
		$listener->handle(new ReservationReleasedEvent($snapshot, ''));
		$listener->handle(new Event());

		self::assertSame(
			['invitation', 'approval_request', 'approval_request', 'approved', 'rejected'],
			array_column($this->sent, 'subject'),
		);
		// Update, approval and rejection clear the requests; the series still exists after the deletion events.
		self::assertSame(['approval_request', 'approval_request', 'approval_request'], array_column($this->dismissed, 'subject'));
	}

	/**
	 * @param list<BookableResource> $resources
	 * @param list<IUser> $participants
	 * @param list<IUser> $invitees
	 */
	private function book(IUser $owner, array $resources, array $participants = [], array $invitees = []): SeriesSnapshot {
		$uids = static fn (array $users): array => array_map(static fn (IUser $user): string => $user->getUID(), $users);
		return $this->service->create($owner, ReservationInput::fromArray([
			'resourceIds' => array_map(static fn (BookableResource $r): int => $r->getId(), $resources),
			'title' => 'Board', 'start' => self::START, 'end' => self::END,
			'participants' => $uids($participants), 'invitees' => $uids($invitees),
			'guests' => [['email' => 'guest@example.com', 'name' => 'Guest']],
		]));
	}

	private function firstId(SeriesSnapshot $snapshot): int {
		$first = $snapshot->reservations[0] ?? null;
		self::assertNotNull($first);
		return $first->getId();
	}

	/**
	 * A notification manager that records instead of delivering.
	 */
	private function manager(): IManager {
		$manager = $this->createMock(IManager::class);
		$manager->method('createNotification')->willReturnCallback(static fn (): INotification => Server::get(IManager::class)->createNotification());
		$manager->method('notify')->willReturnCallback(function (INotification $notification): void {
			if ($this->failing) {
				throw new RuntimeException('Notifications are down');
			}
			$this->sent[] = [
				'user' => $notification->getUser(),
				'subject' => $notification->getSubject(),
				'parameters' => $notification->getSubjectParameters(),
				'object' => $notification->getObjectId(),
			];
			self::assertSame('interspace', $notification->getApp());
			self::assertSame(ReservationNotifications::OBJECT_TYPE, $notification->getObjectType());
		});
		$manager->method('markProcessed')->willReturnCallback(function (INotification $notification): void {
			if ($this->failing) {
				throw new RuntimeException('Notifications are down');
			}
			$this->dismissed[] = ['user' => $notification->getUser(), 'subject' => $notification->getSubject(), 'object' => $notification->getObjectId()];
		});
		return $manager;
	}

	private function logger(): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(function (string|\Stringable $message): void {
			$this->errors[] = (string)$message;
		});
		return $logger;
	}
}
