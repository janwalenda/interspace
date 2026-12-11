<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\BackgroundJob\NotifyWaitlist;
use OCA\Interspace\Calendar\IcsBuilder;
use OCA\Interspace\Controller\WaitlistController;
use OCA\Interspace\Db\AccessoryMapper;
use OCA\Interspace\Db\BlackoutTimeMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Db\WaitlistRequestMapper;
use OCA\Interspace\Domain\Enum\ChangeScope;
use OCA\Interspace\Domain\Enum\MailType;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Domain\Waitlist\WaitlistMatcher;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Listener\WaitlistListener;
use OCA\Interspace\Mail\DeclineTexts;
use OCA\Interspace\Mail\ReservationMailer;
use OCA\Interspace\Service\Input\PermissionInput;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\Input\WaitlistInput;
use OCA\Interspace\Service\NotificationPreferences;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ResourceService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCA\Interspace\Service\SettingsService;
use OCA\Interspace\Service\WaitlistService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\Mail\CapturingMailer;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IDateTimeFormatter;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Mail\IMailer;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;

#[CoversClass(WaitlistService::class)]
#[CoversClass(WaitlistController::class)]
#[CoversClass(WaitlistListener::class)]
#[CoversClass(NotifyWaitlist::class)]
#[CoversClass(WaitlistRequestMapper::class)]
#[CoversClass(WaitlistInput::class)]
final class WaitlistServiceTest extends DatabaseTestCase {
	/** 2027-01-11 10:00 Europe/Berlin */
	private const START = 1_799_658_000;
	private const END = self::START + 3_600;
	private const BEFORE = self::START - 86_400;

	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $bob;
	private static IUser $carol;

	private BookableResource $room;
	private BookableResource $lab;
	private CapturingMailer $mailer;
	private int $now = self::BEFORE;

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
		$this->lab = $this->fixtures->resource($schedule, 'Lab');
		$this->mailer = new CapturingMailer(Server::get(IMailer::class));
		$this->now = self::BEFORE;
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		Server::get(NotificationPreferences::class)->setEnabled(self::$bob, MailType::WaitlistAvailable, true);
		parent::tearDown();
	}

	public function testJoiningNeedsABookedFutureTime(): void {
		$this->book(self::$alice, '10:00', '11:00');
		$waitlist = $this->service();

		$request = $waitlist->join(self::$bob, $this->input($this->room, self::START, self::END));
		self::assertSame(self::$bob->getUID(), $request->getUserId());
		self::assertSame(self::START, $request->getStartsAt());
		self::assertSame($request->getId(), $waitlist->join(self::$bob, $this->input($this->room, self::START, self::END))->getId());
		// Part of the booked hour is enough.
		$waitlist->join(self::$bob, $this->input($this->room, self::START + 1_800, self::END + 1_800));
		self::assertCount(2, $waitlist->requestsOf(self::$bob));
		self::assertSame([], $waitlist->requestsOf(self::$carol));

		$this->assertCode(WaitlistService::CODE_ALREADY_FREE, fn () => $waitlist->join(self::$bob, $this->input($this->lab, self::START, self::END)));
		$this->assertCode(WaitlistService::CODE_ALREADY_FREE, fn () => $waitlist->join(self::$bob, $this->input($this->room, self::END, self::END + 3_600)));
		$this->assertThrows(NotFoundException::class, fn () => $waitlist->join(self::$bob, $this->input($this->room, self::START, self::END, PHP_INT_MAX)));
		$this->now = self::START;
		$this->assertCode(WaitlistService::CODE_STARTED, fn () => $waitlist->join(self::$bob, $this->input($this->room, self::START, self::END)));
		// Only the request for 10:30 has not started yet.
		self::assertSame([self::START + 1_800], array_map(static fn ($r): int => $r->getStartsAt(), $waitlist->requestsOf(self::$bob)));
	}

	public function testOnlyPeopleWhoMayBookCanWait(): void {
		$this->book(self::$alice, '10:00', '11:00');
		Server::get(ResourceService::class)->setPermissions($this->room->getId(), [new PermissionInput(PrincipalType::User, self::$alice->getUID(), PermissionLevel::Book)]);

		$this->assertThrows(ForbiddenException::class, fn () => $this->service()->join(self::$bob, $this->input($this->room, self::START, self::END)));
		$this->assertThrows(ValidationException::class, fn () => WaitlistInput::fromArray(['resourceId' => 1, 'start' => '2027-01-11T11:00:00+01:00', 'end' => '2027-01-11T10:00:00+01:00']));
	}

	public function testWaitingPeopleAreToldOnceTheTimeIsFree(): void {
		$booked = $this->book(self::$alice, '10:00', '12:00');
		$waitlist = $this->service();
		$waitlist->join(self::$bob, $this->input($this->room, self::START, self::END));
		$waitlist->join(self::$carol, $this->input($this->room, self::START + 3_600, self::END + 3_600));
		self::assertSame(0, $waitlist->notifyFreed([$this->room->getId()]));

		$this->deleteQuietly($booked);
		self::assertSame(0, $waitlist->notifyFreed([$this->lab->getId()]));
		self::assertSame(2, $waitlist->notifyFreed([$this->room->getId()]));

		self::assertSame([
			self::$testUsers->email('bob') . ': Free again: Board room',
			self::$testUsers->email('carol') . ': Free again: Board room',
		], $this->mailer->summary());
		self::assertStringContainsString('The time you are waiting for is free again.', $this->mailer->sent[0]->text());
		self::assertSame([], $waitlist->requestsOf(self::$bob));
		self::assertSame(0, $waitlist->notifyFreed());
	}

	public function testRequestsWithoutMailAreRemovedToo(): void {
		$booked = $this->book(self::$alice, '10:00', '11:00');
		$waitlist = $this->service();
		$waitlist->join(self::$bob, $this->input($this->room, self::START, self::END));
		$waitlist->join(self::$carol, $this->input($this->room, self::START, self::END));
		Server::get(NotificationPreferences::class)->setEnabled(self::$bob, MailType::WaitlistAvailable, false);
		Server::get(ResourceService::class)->setPermissions($this->room->getId(), [new PermissionInput(PrincipalType::User, self::$bob->getUID(), PermissionLevel::Book)]);

		$this->deleteQuietly($booked);
		$waitlist->notifyFreed();

		// Bob opted out of the mail and Carol may not book anymore.
		self::assertSame([], $this->mailer->summary());
		self::assertSame([], $waitlist->requestsOf(self::$bob));
		self::assertSame([], $waitlist->requestsOf(self::$carol));
	}

	public function testStartedRequestsAndUnavailableResourcesAreNotAnnounced(): void {
		$booked = $this->book(self::$alice, '10:00', '11:00');
		$waitlist = $this->service();
		$waitlist->join(self::$bob, $this->input($this->room, self::START, self::END));
		$this->deleteQuietly($booked);
		$this->room->setResourceStatus(ResourceStatus::Unavailable);
		Server::get(BookableResourceMapper::class)->update($this->room);

		self::assertSame(0, $waitlist->notifyFreed());
		self::assertCount(1, $waitlist->requestsOf(self::$bob));

		$this->now = self::START;
		self::assertSame(0, $waitlist->notifyFreed());
		$this->now = self::BEFORE;
		self::assertSame([], $waitlist->requestsOf(self::$bob));
		self::assertSame([], $this->mailer->summary());
	}

	public function testCancellingTellsWaitingPeopleRightAway(): void {
		$booked = $this->book(self::$alice, '10:00', '11:00');
		$this->service()->join(self::$bob, $this->input($this->room, self::START, self::END));

		Server::get(ReservationService::class)->delete(self::$alice, $this->firstId($booked), ChangeScope::All);

		self::assertSame([], Server::get(WaitlistRequestMapper::class)->findByUser(self::$bob->getUID()));
	}

	public function testOthersCannotSeeOrRemoveRequests(): void {
		$this->book(self::$alice, '10:00', '11:00');
		$waitlist = $this->service();
		$id = $waitlist->join(self::$bob, $this->input($this->room, self::START, self::END))->getId();

		$this->assertThrows(NotFoundException::class, fn () => $waitlist->leave(self::$carol, $id));
		$this->assertThrows(NotFoundException::class, fn () => $waitlist->leave(self::$bob, PHP_INT_MAX));
		$waitlist->leave(self::$bob, $id);
		self::assertSame([], $waitlist->requestsOf(self::$bob));
	}

	public function testControllerAndJob(): void {
		$this->book(self::$alice, '10:00', '11:00');
		$controller = Server::get(WaitlistController::class);
		TestUsers::signIn(self::$bob);

		$created = $controller->create($this->room->getId(), '2027-01-11T10:00:00+01:00', '2027-01-11T11:00:00+01:00');
		self::assertSame(Http::STATUS_OK, $created->getStatus());
		$entry = $created->getData();
		self::assertSame(['resourceId' => $this->room->getId(), 'start' => '2027-01-11T09:00:00+00:00', 'end' => '2027-01-11T10:00:00+00:00'], array_diff_key($entry, ['id' => 0, 'createdAt' => '']));
		self::assertSame([$entry], $controller->index()->getData());
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->create($this->lab->getId(), '2027-01-11T10:00:00+01:00', '2027-01-11T11:00:00+01:00')->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->create($this->room->getId(), 'soon', '2027-01-11T11:00:00+01:00')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->create(PHP_INT_MAX, '2027-01-11T10:00:00+01:00', '2027-01-11T11:00:00+01:00')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->destroy(PHP_INT_MAX)->getStatus());
		self::assertSame(Http::STATUS_NO_CONTENT, $controller->destroy($entry['id'] ?? 0)->getStatus());
		self::assertSame([], $controller->index()->getData());
		Server::get(ResourceService::class)->setPermissions($this->room->getId(), [new PermissionInput(PrincipalType::User, self::$alice->getUID(), PermissionLevel::Book)]);
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->create($this->room->getId(), '2027-01-11T10:00:00+01:00', '2027-01-11T11:00:00+01:00')->getStatus());

		$job = Server::get(NotifyWaitlist::class);
		$job->setLastRun(0);
		$job->start(Server::get(IJobList::class));
		self::assertSame(NotifyWaitlist::INTERVAL, $job->getInterval());
	}

	private function service(): WaitlistService {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn (): int => $this->now);
		$mailer = new ReservationMailer(
			$this->mailer,
			Server::get(IFactory::class),
			Server::get(IDateTimeFormatter::class),
			Server::get(IURLGenerator::class),
			Server::get(IUserManager::class),
			Server::get(BookableResourceMapper::class),
			Server::get(AccessoryMapper::class),
			Server::get(ScheduleService::class),
			Server::get(PermissionService::class),
			Server::get(NotificationPreferences::class),
			Server::get(IcsBuilder::class),
			Server::get(DeclineTexts::class),
			Server::get(LoggerInterface::class),
		);
		return new WaitlistService(
			Server::get(WaitlistRequestMapper::class),
			Server::get(BookableResourceMapper::class),
			Server::get(ReservationMapper::class),
			Server::get(BlackoutTimeMapper::class),
			Server::get(PermissionService::class),
			Server::get(SettingsService::class),
			new WaitlistMatcher(),
			$mailer,
			Server::get(IUserManager::class),
			$time,
		);
	}

	private function input(BookableResource $resource, int $start, int $end, ?int $resourceId = null): WaitlistInput {
		return new WaitlistInput(
			$resourceId ?? $resource->getId(),
			new \DateTimeImmutable('@' . $start),
			new \DateTimeImmutable('@' . $end),
		);
	}

	private function book(IUser $owner, string $start, string $end): SeriesSnapshot {
		return Server::get(ReservationService::class)->create($owner, ReservationInput::fromArray([
			'resourceIds' => [$this->room->getId()],
			'title' => 'Sync',
			'start' => "2027-01-11T{$start}:00+01:00",
			'end' => "2027-01-11T{$end}:00+01:00",
		]));
	}

	/**
	 * Delete a reservation without the event listeners, so the service under test does the work.
	 */
	private function deleteQuietly(SeriesSnapshot $snapshot): void {
		$mapper = Server::get(ReservationMapper::class);
		foreach ($snapshot->reservations as $reservation) {
			$mapper->delete($reservation);
		}
	}

	private function firstId(SeriesSnapshot $snapshot): int {
		return ($snapshot->reservations[0] ?? self::fail('No occurrence'))->getId();
	}

	/**
	 * @param callable(): mixed $call
	 */
	private function assertCode(string $code, callable $call): void {
		try {
			$call();
		} catch (ValidationException $e) {
			self::assertSame($code, $e->errors[0]->code ?? null);
			return;
		}
		self::fail("Expected {$code}");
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
