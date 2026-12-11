<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Mail;

use OCA\Interspace\Calendar\IcsBuilder;
use OCA\Interspace\Db\AccessoryMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\MailType;
use OCA\Interspace\Mail\DeclineTexts;
use OCA\Interspace\Mail\ReservationMailer;
use OCA\Interspace\Service\AccessoryService;
use OCA\Interspace\Service\Input\AccessoryInput;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\NotificationPreferences;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\Config\IUserConfig;
use OCP\IDateTimeFormatter;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Mail\IMailer;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;

#[CoversClass(ReservationMailer::class)]
#[CoversClass(NotificationPreferences::class)]
final class ReservationMailerTest extends DatabaseTestCase {
	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $bob;
	private static IUser $facility;

	private CapturingMailer $mailer;
	private ReservationMailer $notifications;
	private BookableResource $room;
	/** @var list<array{string, array<array-key, mixed>}> */
	private array $logged = [];

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('facility');
		self::$alice = self::$testUsers->user('alice');
		self::$bob = self::$testUsers->user('bob');
		self::$facility = self::$testUsers->user('facility', ['facility']);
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
		Server::get(PermissionService::class)->setAdminGroups(AdminScope::Resource, $this->room->getId(), [self::$testUsers->groupId('facility')]);

		$this->mailer = new CapturingMailer(Server::get(IMailer::class));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(function (string|\Stringable $message, array $context = []): void {
			$this->logged[] = [(string)$message, $context];
		});
		$this->notifications = new ReservationMailer(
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
			$logger,
		);
	}

	#[\Override]
	protected function tearDown(): void {
		$preferences = Server::get(NotificationPreferences::class);
		foreach ([self::$alice, self::$bob, self::$facility] as $user) {
			foreach (MailType::cases() as $type) {
				$preferences->setEnabled($user, $type, true);
			}
		}
		parent::tearDown();
	}

	public function testNewReservationNotifiesOwnerParticipantsAndGuests(): void {
		$snapshot = $this->book(['participants' => [self::$bob->getUID()], 'guests' => [['email' => 'guest@example.com', 'name' => 'Guest']]]);

		$this->notifications->created($snapshot, self::$alice->getUID());

		self::assertSame([
			self::$testUsers->email('alice') . ': Reservation confirmed: Board meeting',
			self::$testUsers->email('bob') . ': Invitation: Board meeting',
			'guest@example.com: Invitation: Board meeting',
		], $this->mailer->summary());
		$confirmation = $this->mailer->sent[0];
		self::assertStringContainsString('Board room', $confirmation->text());
		self::assertStringContainsString($snapshot->series->getReference(), $confirmation->text());
		self::assertStringContainsString('January 11, 2027', $confirmation->text());
		self::assertCount(1, $confirmation->attachments);
		self::assertSame(IcsBuilder::CONTENT_TYPE, $confirmation->attachments[0]->contentType);
		self::assertSame('reservation.ics', $confirmation->attachments[0]->filename);
		self::assertStringContainsString('METHOD:PUBLISH', $confirmation->attachments[0]->body);
		self::assertStringContainsString('SUMMARY:Board meeting', $confirmation->attachments[0]->body);
	}

	public function testPendingReservationsAskAdministratorsForApproval(): void {
		$this->room->setRequiresApproval(true);
		Server::get(BookableResourceMapper::class)->update($this->room);
		$snapshot = $this->book([]);

		$this->notifications->created($snapshot, self::$alice->getUID());

		self::assertSame([
			self::$testUsers->email('alice') . ': Reservation requested: Board meeting',
			self::$testUsers->email('facility') . ': Approval needed: Board meeting',
		], $this->mailer->summary());
		self::assertSame([], $this->mailer->sent[1]->attachments);
	}

	public function testChangesNotifyEverybodyExceptTheActor(): void {
		$snapshot = $this->book(['participants' => [self::$bob->getUID()]]);

		$this->notifications->updated($snapshot, self::$facility->getUID());
		$this->notifications->deleted($snapshot, self::$alice->getUID());

		self::assertSame([
			self::$testUsers->email('alice') . ': Reservation changed: Board meeting',
			self::$testUsers->email('bob') . ': Reservation changed: Board meeting',
			self::$testUsers->email('bob') . ': Reservation cancelled: Board meeting',
		], $this->mailer->summary());
		self::assertStringContainsString('METHOD:CANCEL', $this->mailer->sent[2]->attachments[0]->body);
		self::assertStringContainsString('STATUS:CANCELLED', $this->mailer->sent[2]->attachments[0]->body);
	}

	public function testDecisionsAreSentToTheOwner(): void {
		$snapshot = $this->book([]);

		$this->notifications->approved($snapshot, self::$facility->getUID());
		$this->notifications->rejected($snapshot, self::$facility->getUID(), 'Board meeting has priority');

		self::assertSame([
			self::$testUsers->email('alice') . ': Reservation approved: Board meeting',
			self::$testUsers->email('alice') . ': Reservation rejected: Board meeting',
		], $this->mailer->summary());
		self::assertStringContainsString('Board meeting has priority', $this->mailer->sent[1]->text());
	}

	public function testMailsAreWrittenInEachRecipientsLanguage(): void {
		$config = Server::get(IUserConfig::class);
		$config->setValueString(self::$bob->getUID(), 'core', 'lang', 'de');
		try {
			$this->notifications->created($this->book(['participants' => [self::$bob->getUID()], 'recurrence' => ['type' => 'daily', 'count' => 3]]), self::$alice->getUID());
		} finally {
			$config->deleteUserConfig(self::$bob->getUID(), 'core', 'lang');
		}

		self::assertSame([
			self::$testUsers->email('alice') . ': Reservation confirmed: Board meeting',
			self::$testUsers->email('bob') . ': Einladung: Board meeting',
		], $this->mailer->summary());
		self::assertStringContainsString('(und 2 weitere Termine)', $this->mailer->sent[1]->text());
		self::assertStringContainsString('hat dich zu einer Reservierung eingeladen.', $this->mailer->sent[1]->text());
	}

	public function testReleasedReservationsAreAnnouncedWithACancellation(): void {
		$this->notifications->released($this->book(['participants' => [self::$bob->getUID()]]));

		self::assertSame([
			self::$testUsers->email('alice') . ': Reservation released: Board meeting',
			self::$testUsers->email('bob') . ': Reservation released: Board meeting',
		], $this->mailer->summary());
		self::assertStringContainsString('Nobody checked in', $this->mailer->sent[0]->text());
		self::assertStringContainsString('METHOD:CANCEL', $this->mailer->sent[0]->attachments[0]->body);
	}

	public function testUsersCanOptOutPerMailType(): void {
		Server::get(NotificationPreferences::class)->setEnabled(self::$bob, MailType::Invitation, false);
		self::assertFalse(Server::get(NotificationPreferences::class)->all(self::$bob)['invitation']);

		$this->notifications->created($this->book(['participants' => [self::$bob->getUID()]]), self::$alice->getUID());

		self::assertSame([self::$testUsers->email('alice') . ': Reservation confirmed: Board meeting'], $this->mailer->summary());
	}

	public function testSendingFailuresAreLoggedAndDoNotStopOtherMails(): void {
		$this->mailer->failFor = [self::$testUsers->email('alice')];

		$this->notifications->created($this->book(['participants' => [self::$bob->getUID()]]), self::$alice->getUID());

		self::assertSame([self::$testUsers->email('bob') . ': Invitation: Board meeting'], $this->mailer->summary());
		self::assertCount(1, $this->logged);
		self::assertSame('created', $this->logged[0][1]['type'] ?? null);
	}

	public function testRecurringReservationsMentionFurtherOccurrences(): void {
		$snapshot = $this->book(['recurrence' => ['type' => 'daily', 'count' => 3]]);

		$this->notifications->created($snapshot, self::$alice->getUID());

		self::assertStringContainsString('(and 2 more occurrences)', $this->mailer->sent[0]->text());
		self::assertSame(3, substr_count($this->mailer->sent[0]->attachments[0]->body, 'BEGIN:VEVENT'));
	}

	public function testBookedAccessoriesAreListed(): void {
		$projector = Server::get(AccessoryService::class)->create(AccessoryInput::fromArray(['name' => 'Projector']))->accessory->getId();

		$this->notifications->created($this->book(['accessories' => [['id' => $projector, 'quantity' => 2]]]), self::$alice->getUID());
		$this->notifications->created($this->book(['start' => '2027-01-11T12:00:00+01:00', 'end' => '2027-01-11T13:00:00+01:00']), self::$alice->getUID());

		self::assertStringContainsString('Accessories', $this->mailer->sent[0]->text());
		self::assertStringContainsString('2 × Projector', $this->mailer->sent[0]->text());
		self::assertStringNotContainsString('Accessories', $this->mailer->sent[1]->text());
	}

	/**
	 * @param array<string, mixed> $extra
	 */
	private function book(array $extra): SeriesSnapshot {
		return Server::get(ReservationService::class)->create(self::$alice, ReservationInput::fromArray($extra + [
			'resourceIds' => [$this->room->getId()],
			'title' => 'Board meeting',
			'start' => '2027-01-11T10:00:00+01:00',
			'end' => '2027-01-11T11:00:00+01:00',
		]));
	}
}
