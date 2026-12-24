<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\BackgroundJob\SendReminders;
use OCA\Interspace\Calendar\IcsBuilder;
use OCA\Interspace\Controller\ReservationController;
use OCA\Interspace\Db\AccessoryMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\ReminderSentMapper;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Domain\Enum\ChangeScope;
use OCA\Interspace\Domain\Reminder\ReminderPlanner;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Mail\DeclineTexts;
use OCA\Interspace\Mail\ReservationMailer;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\NotificationPreferences;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ReminderService;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\SeriesSnapshot;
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

#[CoversClass(ReminderService::class)]
#[CoversClass(ReminderSentMapper::class)]
#[CoversClass(SendReminders::class)]
#[CoversClass(ReservationMailer::class)]
final class ReminderServiceTest extends DatabaseTestCase {
	/** 2027-01-11 10:00 Europe/Berlin */
	private const START = 1_799_658_000;

	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $bob;

	private CapturingMailer $mailer;
	private BookableResource $room;
	private int $now = 0;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$alice = self::$testUsers->user('alice');
		self::$bob = self::$testUsers->user('bob');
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
		$this->mailer = new CapturingMailer(Server::get(IMailer::class));
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testRemindersAreSentOnceWhenDue(): void {
		$this->book(['participants' => [self::$bob->getUID()], 'reminders' => ['beforeStart' => 30, 'beforeEnd' => 10]]);

		self::assertSame(0, $this->sendAt(self::START - 31 * 60));
		self::assertSame(1, $this->sendAt(self::START - 30 * 60));
		self::assertSame([
			self::$testUsers->email('alice') . ': Reminder: Board meeting',
			self::$testUsers->email('bob') . ': Reminder: Board meeting',
		], $this->mailer->summary());
		self::assertStringContainsString('The reservation starts soon.', $this->mailer->sent[0]->text());
		self::assertSame([], $this->mailer->sent[0]->attachments);
		self::assertSame(0, $this->sendAt(self::START - 20 * 60));

		self::assertSame(1, $this->sendAt(self::START + 3_600 - 5 * 60));
		self::assertSame(self::$testUsers->email('alice') . ': Reminder: Board meeting ends soon', $this->mailer->summary()[2] ?? null);
		self::assertSame(0, $this->sendAt(self::START + 3_600));
	}

	public function testSeriesRemindEveryOccurrenceSeparately(): void {
		$this->book(['reminders' => ['beforeStart' => 60], 'recurrence' => ['type' => 'daily', 'count' => 2]]);

		self::assertSame(1, $this->sendAt(self::START - 10 * 60));
		self::assertStringNotContainsString('more occurrence', $this->mailer->sent[0]->text());
		self::assertSame(0, $this->sendAt(self::START - 5 * 60));
		self::assertSame(1, $this->sendAt(self::START + 86_400 - 10 * 60));
	}

	public function testPendingAndUnremindedReservationsAreSkipped(): void {
		$this->book([]);
		$this->room->setRequiresApproval(true);
		Server::get(BookableResourceMapper::class)->update($this->room);
		$this->book(['reminders' => ['beforeStart' => 30]], '13:00');

		self::assertSame(0, $this->sendAt(self::START - 60));
		self::assertSame(0, $this->sendAt(self::START + 3 * 3_600 - 60));
	}

	public function testChangesKeepOrReplaceTheReminders(): void {
		$snapshot = $this->book(['reminders' => ['beforeStart' => 30]]);
		$first = ($snapshot->reservations[0] ?? self::fail('No occurrence'))->getId();
		$service = Server::get(ReservationService::class);

		$moved = $service->update(self::$alice, $first, ChangeScope::All, $this->input([], '14:00'));
		self::assertSame(30, $moved->series->getReminderStart());
		// The moved reservation is reminded at its new time, also if it had been reminded before.
		self::assertSame(1, $this->sendAt(self::START + 4 * 3_600 - 20 * 60));

		$cleared = $service->update(self::$alice, $first, ChangeScope::All, $this->input(['reminders' => ['beforeStart' => null, 'beforeEnd' => null]], '15:00'));
		self::assertNull($cleared->series->getReminderStart());
		self::assertSame(0, $this->sendAt(self::START + 5 * 3_600 - 60));
	}

	public function testInputAndApi(): void {
		$this->assertInvalid(['reminders' => ['beforeStart' => -1]]);
		$this->assertInvalid(['reminders' => ['beforeEnd' => 24 * 60 + 1]]);

		TestUsers::signIn(self::$alice);
		$response = Server::get(ReservationController::class)->create([$this->room->getId()], 'Sync', '2027-01-11T10:00:00+01:00', '2027-01-11T11:00:00+01:00', reminders: ['beforeStart' => 15, 'beforeEnd' => null]);
		self::assertSame(Http::STATUS_CREATED, $response->getStatus());
		self::assertSame(['beforeStart' => 15, 'beforeEnd' => null], $response->getData()['reminders'] ?? null);
	}

	public function testBackgroundJobRunsTheService(): void {
		$job = Server::get(SendReminders::class);
		$job->setLastRun(0);
		$job->start(Server::get(IJobList::class));

		self::assertSame(SendReminders::INTERVAL, $job->getInterval());
	}

	/**
	 * @param array<string, mixed> $extra
	 */
	private function input(array $extra, string $start = '10:00'): ReservationInput {
		$end = sprintf('%02d:00', (int)substr($start, 0, 2) + 1);
		return ReservationInput::fromArray($extra + [
			'resourceIds' => [$this->room->getId()],
			'title' => 'Board meeting',
			'start' => "2027-01-11T{$start}:00+01:00",
			'end' => "2027-01-11T{$end}:00+01:00",
		]);
	}

	/**
	 * @param array<string, mixed> $extra
	 */
	private function book(array $extra, string $start = '10:00'): SeriesSnapshot {
		return Server::get(ReservationService::class)->create(self::$alice, $this->input($extra, $start));
	}

	/**
	 * @param array<string, mixed> $extra
	 */
	private function assertInvalid(array $extra): void {
		try {
			$this->input($extra);
			self::fail('Expected a validation error');
		} catch (ValidationException $e) {
			self::assertStringStartsWith('reminders.', $e->errors[0]->field);
		}
	}

	private function sendAt(int $now): int {
		$this->now = $now;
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
		return (new ReminderService(
			Server::get(ReservationMapper::class),
			Server::get(ReminderSentMapper::class),
			Server::get(ReservationService::class),
			$mailer,
			new ReminderPlanner(),
			$time,
		))->sendDue();
	}
}
