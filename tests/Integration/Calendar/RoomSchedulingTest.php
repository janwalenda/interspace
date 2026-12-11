<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Calendar;

use OCA\Interspace\Calendar\IcsBuilder;
use OCA\Interspace\Calendar\RoomBackend;
use OCA\Interspace\Calendar\Scheduling\DeclineReason;
use OCA\Interspace\Calendar\Scheduling\InvitationParser;
use OCA\Interspace\Calendar\Scheduling\PartStat;
use OCA\Interspace\Calendar\Scheduling\ReplyFactory;
use OCA\Interspace\Calendar\Scheduling\RoomScheduler;
use OCA\Interspace\Calendar\Scheduling\RoomSchedulingPlugin;
use OCA\Interspace\Db\AccessoryMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\CalendarLink;
use OCA\Interspace\Db\CalendarLinkMapper;
use OCA\Interspace\Db\SeriesAccessory;
use OCA\Interspace\Domain\Enum\ChangeScope;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Event\ReservationApprovedEvent;
use OCA\Interspace\Event\ReservationCreatedEvent;
use OCA\Interspace\Event\ReservationDeletedEvent;
use OCA\Interspace\Event\ReservationRejectedEvent;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Listener\CalendarReplyListener;
use OCA\Interspace\Listener\SabrePluginListener;
use OCA\Interspace\Mail\DeclineTexts;
use OCA\Interspace\Mail\ReservationMailer;
use OCA\Interspace\Service\AccessoryService;
use OCA\Interspace\Service\Input\AccessoryInput;
use OCA\Interspace\Service\Input\PermissionInput;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\NotificationPreferences;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ResourceService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\Mail\CapturedMessage;
use OCA\Interspace\Tests\Integration\Mail\CapturingMailer;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Calendar\IManager;
use OCP\IDateTimeFormatter;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Mail\IMailer;
use OCP\SabrePluginEvent;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;
use Sabre\CalDAV\Schedule\Plugin as SchedulePlugin;
use Sabre\DAV\Server as DavServer;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\ITip\Message;
use Sabre\VObject\Reader;

#[CoversClass(RoomScheduler::class)]
#[CoversClass(RoomSchedulingPlugin::class)]
#[CoversClass(CalendarReplyListener::class)]
#[CoversClass(SabrePluginListener::class)]
#[CoversClass(RoomBackend::class)]
#[CoversClass(DeclineTexts::class)]
#[CoversClass(DeclineReason::class)]
#[CoversClass(ReservationMailer::class)]
#[CoversClass(CalendarLinkMapper::class)]
final class RoomSchedulingTest extends DatabaseTestCase {
	private const DAY = '20270111';

	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $bob;

	private CapturingMailer $mailer;
	private RoomScheduler $scheduler;
	private BookableResource $room;
	private string $roomAddress;
	private string $aliceAddress;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$alice = self::$testUsers->user('alice');
		self::$bob = self::$testUsers->user('bob', ['admin']);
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
		$this->roomAddress = 'mailto:' . Server::get(RoomBackend::class)->emailOf($this->room->getId());
		$this->aliceAddress = 'mailto:' . self::$testUsers->email('alice');
		$this->mailer = new CapturingMailer(Server::get(IMailer::class));
		$this->scheduler = new RoomScheduler(
			Server::get(RoomBackend::class),
			Server::get(BookableResourceMapper::class),
			Server::get(ScheduleService::class),
			Server::get(ReservationService::class),
			Server::get(AccessoryService::class),
			Server::get(CalendarLinkMapper::class),
			new InvitationParser(),
			$this->mailer(),
			Server::get(IUserManager::class),
			Server::get(IFactory::class),
			Server::get(ITimeFactory::class),
		);
	}

	public function testRoomAddressesMapToResources(): void {
		$rooms = Server::get(RoomBackend::class);
		$email = $rooms->emailOf(42);

		self::assertMatchesRegularExpression('/^interspace-room-42@.+$/', $email);
		self::assertSame(42, $rooms->resourceIdOf($email));
		self::assertSame(42, $rooms->resourceIdOf('MAILTO:' . strtoupper($email)));
		self::assertNull($rooms->resourceIdOf('interspace-room-42@elsewhere.example'));
		self::assertNull($rooms->resourceIdOf('interspace-room-0' . substr($email, strlen('interspace-room-42'))));
		self::assertNull($rooms->resourceIdOf('mailto:alice@example.com'));
		self::assertTrue($this->scheduler->isRoom($email));
		self::assertFalse($this->scheduler->isRoom($this->aliceAddress));
	}

	public function testInvitationsBecomeReservationsAndFollowChangesAndCancellation(): void {
		self::assertSame(PartStat::Accepted, $this->request('weekly-sync', '090000', '100000'));
		$link = $this->link('weekly-sync');
		self::assertSame(self::$alice->getUID(), $link->getOrganizerUid());
		self::assertSame($this->roomAddress, $link->getRoomAddress());
		self::assertSame($this->aliceAddress, $link->getOrganizerAddress());
		$snapshot = Server::get(ReservationService::class)->snapshot($link->getSeriesId());
		self::assertSame('Sync', $snapshot->series->getTitle());
		self::assertSame(self::$alice->getUID(), $snapshot->series->getOwnerUid());
		self::assertSame(1_799_658_000, $snapshot->reservations[0]->getStartsAt());

		self::assertSame(PartStat::Accepted, $this->request('weekly-sync', '110000', '120000', sequence: 1));
		$moved = $this->link('weekly-sync');
		self::assertSame($link->getSeriesId(), $moved->getSeriesId());
		self::assertSame(1, $moved->getSequence());
		self::assertSame(1_799_665_200, Server::get(ReservationService::class)->snapshot($moved->getSeriesId())->reservations[0]->getStartsAt());

		// Accessories added in Interspace survive later changes of the event.
		$projector = Server::get(AccessoryService::class)->create(AccessoryInput::fromArray(['name' => 'Projector']))->accessory->getId();
		Server::get(ReservationService::class)->update(self::$alice, $this->firstId('weekly-sync'), ChangeScope::All, ReservationInput::fromArray([
			'resourceIds' => [$this->room->getId()], 'title' => 'Sync',
			'start' => '2027-01-11T11:00:00+01:00', 'end' => '2027-01-11T12:00:00+01:00',
			'accessories' => [['id' => $projector, 'quantity' => 1]],
		]));
		self::assertSame(PartStat::Accepted, $this->request('weekly-sync', '120000', '130000', sequence: 2));
		$accessories = Server::get(ReservationService::class)->snapshot($moved->getSeriesId())->accessories;
		self::assertSame([[$projector, 1]], array_map(static fn (SeriesAccessory $a): array => [$a->getAccessoryId(), $a->getQuantity()], $accessories));

		$this->scheduler->cancel($this->roomAddress, 'weekly-sync');
		self::assertNull(Server::get(CalendarLinkMapper::class)->findByEvent('weekly-sync', $this->room->getId()));
		$this->assertSeriesGone($link->getSeriesId());
		$this->scheduler->cancel($this->roomAddress, 'unknown-event');
		$this->scheduler->cancel('mailto:alice@example.com', 'weekly-sync');
		// Confirmations come from the regular mail listener; this mailer only sees declines.
		self::assertSame([], $this->mailer->sent);
	}

	public function testBrokenRulesDeclineAndReleaseTheEarlierBooking(): void {
		self::assertSame(PartStat::Accepted, $this->request('moved', '090000', '100000'));
		$seriesId = $this->link('moved')->getSeriesId();

		self::assertSame(PartStat::Declined, $this->request('moved', '093000', '103000', sequence: 1));

		self::assertNull(Server::get(CalendarLinkMapper::class)->findByEvent('moved', $this->room->getId()));
		$this->assertSeriesGone($seriesId);
		$declined = $this->sentMail(0);
		self::assertSame('Room declined: Sync', $declined->subject());
		self::assertStringContainsString('Board room was not booked for your calendar event', $declined->text());
		self::assertStringContainsString('The event must start and end at the time slots of Board room.', $declined->text());
		self::assertStringContainsString('January 11, 2027', $declined->text());
	}

	public function testRoomsThatNeedApprovalAnswerTentatively(): void {
		$this->room->setRequiresApproval(true);
		Server::get(BookableResourceMapper::class)->update($this->room);

		self::assertSame(PartStat::Tentative, $this->request('pending', '090000', '100000'));
	}

	public function testCalendarBookingsGetTheAccessoriesTheRoomRequires(): void {
		$cable = Server::get(AccessoryService::class)->create(AccessoryInput::fromArray([
			'name' => 'Cable', 'quantity' => 1, 'resources' => [['resourceId' => $this->room->getId(), 'minQuantity' => 1]],
		]))->accessory->getId();

		self::assertSame(PartStat::Accepted, $this->request('with-cable', '090000', '100000'));
		$accessories = Server::get(ReservationService::class)->snapshot($this->link('with-cable')->getSeriesId())->accessories;
		self::assertSame([[$cable, 1]], array_map(static fn (SeriesAccessory $a): array => [$a->getAccessoryId(), $a->getQuantity()], $accessories));

		Server::get(AccessoryService::class)->update($cable, AccessoryInput::fromArray([
			'name' => 'Cable', 'quantity' => 0, 'resources' => [['resourceId' => $this->room->getId(), 'minQuantity' => 1]],
		]));
		self::assertSame(PartStat::Declined, $this->request('no-cable', '110000', '120000'));
		self::assertStringContainsString('Cable is fully booked at this time.', $this->sentMail(0)->text());
	}

	public function testUnknownOrganizersRoomsAndUnsupportedEventsAreDeclined(): void {
		self::assertSame(PartStat::Declined, $this->scheduler->request('mailto:nobody@example.com', $this->roomAddress, $this->calendar('x', '090000', '100000')));
		self::assertSame(PartStat::Declined, $this->scheduler->request($this->aliceAddress, $this->aliceAddress, $this->calendar('x', '090000', '100000')));
		self::assertSame([], $this->mailer->sent);

		$hidden = $this->fixtures->resource(Server::get(ScheduleService::class)->find($this->room->getScheduleId()), 'Secret', ResourceStatus::Hidden);
		$hiddenAddress = 'mailto:' . Server::get(RoomBackend::class)->emailOf($hidden->getId());
		self::assertSame(PartStat::Declined, $this->scheduler->request($this->aliceAddress, $hiddenAddress, $this->calendar('x', '090000', '100000')));
		self::assertStringContainsString('The room does not exist anymore.', $this->sentMail(0)->text());

		$allDay = Reader::read("BEGIN:VCALENDAR\nVERSION:2.0\nPRODID:-//Test//EN\nMETHOD:REQUEST\nBEGIN:VEVENT\nUID:all-day\nDTSTAMP:20261120T120000Z\nDTSTART;VALUE=DATE:20270111\nSUMMARY:Offsite\nEND:VEVENT\nEND:VCALENDAR\n");
		self::assertInstanceOf(VCalendar::class, $allDay);
		self::assertSame(PartStat::Declined, $this->scheduler->request($this->aliceAddress, $this->roomAddress, $allDay));
		self::assertSame('Room declined: Offsite', $this->sentMail(1)->subject());
		self::assertStringContainsString('All-day events cannot book rooms.', $this->sentMail(1)->text());
	}

	public function testOrganizersWithoutPermissionAreDeclined(): void {
		Server::get(ResourceService::class)->setPermissions($this->room->getId(), [new PermissionInput(PrincipalType::User, self::$bob->getUID(), PermissionLevel::Book)]);

		self::assertSame(PartStat::Declined, $this->request('forbidden', '090000', '100000'));
		self::assertStringContainsString('You may not book Board room.', $this->sentMail(0)->text());
	}

	public function testEveryDeclineReasonHasAText(): void {
		$l = Server::get(IFactory::class)->get('interspace', 'en');
		$texts = Server::get(DeclineTexts::class);
		$codes = [
			DeclineReason::ALL_DAY, DeclineReason::ENDLESS, DeclineReason::TOO_MANY, DeclineReason::MOVED_OCCURRENCE,
			DeclineReason::NO_EVENT, DeclineReason::INVALID, DeclineReason::UNKNOWN_ROOM, 'conflict', 'in_past',
			'multi_day_not_allowed', 'not_permitted', 'resource_unavailable', 'slot_not_bookable', 'not_aligned_to_slots',
		];
		$generic = $texts->text($l, new DeclineReason('something_new'), 'Room');
		self::assertSame('Room cannot be booked for this event.', $generic);
		foreach ($codes as $code) {
			self::assertNotSame($generic, $texts->text($l, new DeclineReason($code), 'Room'), $code);
		}
		self::assertSame('Room allows at most 1 participant.', $texts->text($l, new DeclineReason('too_many_participants', ['max' => 1]), 'Room'));
		self::assertSame('Room must be booked for at least 30 minutes.', $texts->text($l, new DeclineReason('duration_too_short', ['minutes' => 30]), 'Room'));
		self::assertSame('Room can be booked for at most 90 minutes.', $texts->text($l, new DeclineReason('duration_too_long', ['minutes' => 90]), 'Room'));
		self::assertSame('Room must be booked at least 60 minutes in advance.', $texts->text($l, new DeclineReason('notice_too_short', ['minutes' => 60]), 'Room'));
		self::assertSame('The event exceeds your booking quota.', $texts->text($l, new DeclineReason('quota_exceeded'), 'Room'));
		self::assertSame('Room is not available: Painting', $texts->text($l, new DeclineReason('blackout', ['title' => 'Painting']), 'Room'));
		self::assertSame('Only 2 × Projector are available at this time.', $texts->text($l, new DeclineReason('accessory_unavailable', ['accessory' => 'Projector', 'quantity' => 2]), 'Room'));
		self::assertSame('Projector is fully booked at this time.', $texts->text($l, new DeclineReason('accessory_unavailable', ['accessory' => 'Projector', 'quantity' => 0]), 'Room'));
		self::assertSame('Room needs at least 1 × Cable.', $texts->text($l, new DeclineReason('accessory_too_few', ['accessory' => 'Cable', 'quantity' => 1]), 'Room'));
		self::assertSame('Room allows at most 3 × Cable.', $texts->text($l, new DeclineReason('accessory_too_many', ['accessory' => 'Cable', 'quantity' => 3]), 'Room'));
		self::assertSame('Cable cannot be booked with Room.', $texts->text($l, new DeclineReason('accessory_not_offered', ['accessory' => 'Cable']), 'Room'));
		self::assertSame('Room can be booked at most 5 minutes in advance.', $texts->text($l, new DeclineReason('notice_too_long', ['minutes' => 5]), 'Room'));
	}

	public function testPluginTakesOverDeliveryToRoomsAndAnswersAfterTheWrite(): void {
		$server = new DavServer();
		$plugin = new RoomSchedulingPlugin($this->scheduler, Server::get(ReplyFactory::class));
		$delivery = new CapturingSchedulePlugin();
		$server->addPlugin($plugin);
		$server->addPlugin($delivery);
		self::assertSame($plugin, $server->getPlugin(RoomSchedulingPlugin::NAME));

		$request = $this->message('REQUEST', 'plugin-event', $this->roomAddress);
		self::assertFalse($server->emit('schedule', [$request]));
		self::assertSame('1.2;Message delivered locally', $request->scheduleStatus);
		self::assertSame([], $delivery->delivered);

		$server->emit('afterCreateFile', ['calendars/alice/personal/event.ics', null]);
		self::assertCount(1, $delivery->delivered);
		self::assertStringContainsString('PARTSTAT=ACCEPTED', $this->delivered($delivery, 0)->message->serialize());
		$server->emit('afterWriteContent', ['calendars/alice/personal/event.ics', null]);
		self::assertCount(1, $delivery->delivered);

		$other = $this->message('REQUEST', 'plugin-event', 'mailto:carol@example.com');
		self::assertTrue($server->emit('schedule', [$other]));
		self::assertNotSame('1.2;Message delivered locally', $other->scheduleStatus);
		self::assertTrue($server->emit('schedule', [$this->message('REPLY', 'plugin-event', $this->roomAddress)]));

		$cancel = $this->message('CANCEL', 'plugin-event', $this->roomAddress);
		self::assertFalse($server->emit('schedule', [$cancel]));
		self::assertNull(Server::get(CalendarLinkMapper::class)->findByEvent('plugin-event', $this->room->getId()));
	}

	public function testPluginWithoutSabreSchedulingKeepsItsAnswers(): void {
		$server = new DavServer();
		$server->addPlugin(new RoomSchedulingPlugin($this->scheduler, Server::get(ReplyFactory::class)));
		$server->emit('schedule', [$this->message('REQUEST', 'lonely', $this->roomAddress)]);

		$server->emit('afterCreateFile', ['calendars/alice/personal/event.ics', null]);
		self::assertNotNull(Server::get(CalendarLinkMapper::class)->findByEvent('lonely', $this->room->getId()));
	}

	public function testListenerAddsThePluginToTheDavServer(): void {
		$server = new DavServer();
		$listener = Server::get(SabrePluginListener::class);

		$listener->handle(new SabrePluginEvent($server));
		$listener->handle(new ReservationCreatedEvent(Server::get(ReservationService::class)->snapshot($this->fixtures->series([], [])->getId()), 'x'));

		self::assertInstanceOf(RoomSchedulingPlugin::class, $server->getPlugin(RoomSchedulingPlugin::NAME));
	}

	public function testDecisionsInInterspaceUpdateTheOrganizersCalendar(): void {
		$this->room->setRequiresApproval(true);
		Server::get(BookableResourceMapper::class)->update($this->room);
		$this->request('approve-me', '090000', '100000', sequence: 2);
		$this->request('reject-me', '110000', '120000');
		$this->request('cancel-me', '130000', '140000');
		$this->request('daily', '150000', '160000', rrule: 'FREQ=DAILY;COUNT=2');

		$replies = [];
		$manager = $this->createMock(IManager::class);
		$manager->method('handleIMipReply')->willReturnCallback(static function (string $principal, string $sender, string $recipient, string $data) use (&$replies): bool {
			$replies[] = [$principal, $sender, $recipient, $data];
			return count($replies) < 3;
		});
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');
		$listener = new CalendarReplyListener(
			Server::get(CalendarLinkMapper::class),
			Server::get(ReservationService::class),
			Server::get(ReplyFactory::class),
			$manager,
			$logger,
		);
		$service = Server::get(ReservationService::class);
		$snapshot = fn (string $uid): SeriesSnapshot => $service->snapshot($this->link($uid)->getSeriesId());
		// The events are handed to the listener directly: the service would also trigger the registered
		// listener, which talks to the real calendar manager.
		$listener->handle(new ReservationApprovedEvent($snapshot('approve-me'), self::$bob->getUID()));
		$listener->handle(new ReservationRejectedEvent($snapshot('reject-me'), self::$bob->getUID(), 'Closed'));
		// A single cancelled occurrence leaves the rest of the series booked.
		$listener->handle(new ReservationDeletedEvent($snapshot('daily'), self::$alice->getUID()));
		$cancelLink = $this->link('cancel-me');
		$cancelled = $snapshot('cancel-me');
		$service->delete(self::$alice, $this->firstId('cancel-me'), ChangeScope::All);
		// The registered listener has already forgotten the link; restore it for the listener under test.
		Server::get(CalendarLinkMapper::class)->insert($this->copy($cancelLink));
		$listener->handle(new ReservationDeletedEvent($cancelled, self::$alice->getUID()));
		$listener->handle(new ReservationApprovedEvent($service->snapshot($this->fixtures->series([], [])->getId()), 'x'));

		self::assertCount(3, $replies);
		self::assertSame(['principals/users/' . self::$alice->getUID(), $this->roomAddress, $this->aliceAddress], array_slice($replies[0], 0, 3));
		self::assertStringContainsString('PARTSTAT=ACCEPTED', $replies[0][3]);
		self::assertStringContainsString('SEQUENCE:2', $replies[0][3]);
		self::assertStringContainsString('UID:reject-me', $replies[1][3]);
		self::assertStringContainsString('PARTSTAT=DECLINED', $replies[1][3]);
		self::assertStringContainsString('UID:cancel-me', $replies[2][3]);
		self::assertStringContainsString('PARTSTAT=DECLINED', $replies[2][3]);
		self::assertNotNull(Server::get(CalendarLinkMapper::class)->findByEvent('approve-me', $this->room->getId()));
		self::assertNull(Server::get(CalendarLinkMapper::class)->findByEvent('reject-me', $this->room->getId()));
		self::assertNull(Server::get(CalendarLinkMapper::class)->findByEvent('cancel-me', $this->room->getId()));
		self::assertNotNull(Server::get(CalendarLinkMapper::class)->findByEvent('daily', $this->room->getId()));
	}

	private function request(string $uid, string $start, string $end, int $sequence = 0, ?string $rrule = null): PartStat {
		return $this->scheduler->request($this->aliceAddress, $this->roomAddress, $this->calendar($uid, $start, $end, $sequence, $rrule));
	}

	private function calendar(string $uid, string $start, string $end, int $sequence = 0, ?string $rrule = null): VCalendar {
		$day = self::DAY;
		$recurrence = $rrule === null ? '' : "RRULE:{$rrule}\n";
		$calendar = Reader::read(<<<ICS
			BEGIN:VCALENDAR
			VERSION:2.0
			PRODID:-//Test//EN
			METHOD:REQUEST
			BEGIN:VEVENT
			UID:{$uid}
			SEQUENCE:{$sequence}
			DTSTAMP:20261120T120000Z
			DTSTART:{$day}T{$start}Z
			DTEND:{$day}T{$end}Z
			{$recurrence}SUMMARY:Sync
			ORGANIZER:{$this->aliceAddress}
			ATTENDEE;CUTYPE=ROOM;RSVP=TRUE:{$this->roomAddress}
			END:VEVENT
			END:VCALENDAR
			ICS);
		self::assertInstanceOf(VCalendar::class, $calendar);
		return $calendar;
	}

	private function message(string $method, string $uid, string $recipient): Message {
		$message = new Message();
		$message->method = $method;
		$message->component = 'VEVENT';
		$message->uid = $uid;
		$message->sequence = 0;
		$message->sender = $this->aliceAddress;
		$message->recipient = $recipient;
		$message->message = $this->calendar($uid, '090000', '100000');
		return $message;
	}

	private function sentMail(int $index): CapturedMessage {
		return $this->mailer->sent[$index] ?? self::fail("No mail #{$index}");
	}

	private function delivered(CapturingSchedulePlugin $delivery, int $index): Message {
		return $delivery->delivered[$index] ?? self::fail("No delivery #{$index}");
	}

	private function copy(CalendarLink $link): CalendarLink {
		$copy = new CalendarLink();
		$copy->setEventUid($link->getEventUid());
		$copy->setResourceId($link->getResourceId());
		$copy->setSeriesId($link->getSeriesId());
		$copy->setOrganizerUid($link->getOrganizerUid());
		$copy->setOrganizerAddress($link->getOrganizerAddress());
		$copy->setRoomAddress($link->getRoomAddress());
		$copy->setSequence($link->getSequence());
		$copy->setCreatedAt($link->getCreatedAt());
		return $copy;
	}

	private function link(string $uid): CalendarLink {
		return Server::get(CalendarLinkMapper::class)->findByEvent($uid, $this->room->getId()) ?? self::fail("No link for {$uid}");
	}

	private function firstId(string $uid): int {
		$reservation = Server::get(ReservationService::class)->snapshot($this->link($uid)->getSeriesId())->reservations[0] ?? null;
		return $reservation?->getId() ?? self::fail("No reservation for {$uid}");
	}

	private function assertSeriesGone(int $seriesId): void {
		$reservations = [];
		try {
			$reservations = Server::get(ReservationService::class)->snapshot($seriesId)->reservations;
		} catch (NotFoundException) {
			// Deleted completely.
		}
		self::assertSame([], $reservations);
	}

	private function mailer(): ReservationMailer {
		return new ReservationMailer(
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
	}
}

/**
 * Sabre's scheduling plugin, reduced to recording what it is asked to deliver.
 */
final class CapturingSchedulePlugin extends SchedulePlugin {
	/** @var list<Message> */
	public array $delivered = [];

	#[\Override]
	public function initialize(DavServer $server): void {
	}

	#[\Override]
	public function scheduleLocalDelivery(Message $iTipMessage): void {
		$this->delivered[] = $iTipMessage;
	}
}
