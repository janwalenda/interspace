<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Calendar;

use DateTimeImmutable;
use OCA\Interspace\Calendar\AppCalendarEvent;
use OCA\Interspace\Calendar\CalendarData;
use OCA\Interspace\Calendar\CalendarProvider;
use OCA\Interspace\Calendar\ReservationCalendar;
use OCA\Interspace\Calendar\ResourceCalendarSource;
use OCA\Interspace\Calendar\Room;
use OCA\Interspace\Calendar\RoomBackend;
use OCA\Interspace\Calendar\RoomDirectory;
use OCA\Interspace\Calendar\UserCalendarSource;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Service\Input\PermissionInput;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ResourceService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\Calendar\Room\IManager;
use OCP\Calendar\Room\IRoomMetadata;
use OCP\Constants;
use OCP\IConfig;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Sabre\VObject\Property;

#[CoversClass(RoomBackend::class)]
#[CoversClass(Room::class)]
#[CoversClass(RoomDirectory::class)]
#[CoversClass(CalendarProvider::class)]
#[CoversClass(ReservationCalendar::class)]
#[CoversClass(UserCalendarSource::class)]
#[CoversClass(ResourceCalendarSource::class)]
#[CoversClass(CalendarData::class)]
final class CalendarIntegrationTest extends DatabaseTestCase {
	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $bob;

	private BookableResource $room;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('staff');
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
		$this->room->setLocation('Floor 3');
		$this->room->setMaxParticipants(7);
		$this->room->setColor('#0082c9');
		Server::get(BookableResourceMapper::class)->update($this->room);
	}

	public function testResourcesArePublishedAsRooms(): void {
		$hidden = $this->fixtures->resource(Server::get(ScheduleService::class)->find($this->room->getScheduleId()), 'Secret', ResourceStatus::Hidden);
		$backend = Server::get(RoomBackend::class);

		self::assertSame(RoomBackend::BACKEND_ID, $backend->getBackendIdentifier());
		self::assertContains((string)$this->room->getId(), $backend->listAllRooms());
		self::assertNotContains((string)$hidden->getId(), $backend->listAllRooms());
		self::assertNull($backend->getRoom((string)$hidden->getId()));
		self::assertNull($backend->getRoom('not-a-number'));
		self::assertContains((string)$this->room->getId(), array_map(static fn (Room $r): string => $r->getId(), $backend->getAllRooms()));

		$room = $backend->getRoom((string)$this->room->getId());
		self::assertNotNull($room);
		self::assertSame('Board room', $room->getDisplayName());
		self::assertSame($backend, $room->getBackend());
		$domain = Server::get(IConfig::class)->getSystemValueString('mail_domain', 'localhost');
		self::assertSame("interspace-room-{$this->room->getId()}@{$domain}", $room->getEMail());
		self::assertSame([], $room->getGroupRestrictions());
		self::assertSame('8', $room->getMetadataForKey(IRoomMetadata::CAPACITY));
		self::assertSame('Floor 3', $room->getMetadataForKey(IRoomMetadata::BUILDING_ADDRESS));
		self::assertSame(Room::TYPE_MEETING_ROOM, $room->getMetadataForKey(IRoomMetadata::ROOM_TYPE));
		self::assertTrue($room->hasMetadataForKey(IRoomMetadata::CAPACITY));
		self::assertFalse($room->hasMetadataForKey(IRoomMetadata::BUILDING_STORY));
		self::assertCount(3, $room->getAllAvailableMetadataKeys());
	}

	public function testGroupRestrictionsFollowPermissions(): void {
		$resources = Server::get(ResourceService::class);
		$backend = Server::get(RoomBackend::class);
		$staff = self::$testUsers->groupId('staff');

		$resources->setPermissions($this->room->getId(), [new PermissionInput(PrincipalType::Group, $staff, PermissionLevel::View), new PermissionInput(PrincipalType::User, self::$alice->getUID(), PermissionLevel::Book)]);
		self::assertSame([$staff], $backend->getRoom((string)$this->room->getId())?->getGroupRestrictions());

		$resources->setPermissions($this->room->getId(), [new PermissionInput(PrincipalType::User, self::$alice->getUID(), PermissionLevel::Book)]);
		self::assertSame([PermissionService::NEXTCLOUD_ADMIN_GROUP], $backend->getRoom((string)$this->room->getId())?->getGroupRestrictions());
	}

	public function testRoomDirectoryIsSyncedAfterChangesAndFailuresAreLogged(): void {
		$db = $this->db;
		$count = function () use ($db): int {
			$qb = $db->getQueryBuilder();
			$qb->select($qb->func()->count('*', 'rooms'))
				->from('calendar_rooms')
				->where($qb->expr()->eq('backend_id', $qb->createNamedParameter(RoomBackend::BACKEND_ID)))
				->andWhere($qb->expr()->eq('resource_id', $qb->createNamedParameter((string)$this->room->getId())));
			return (int)$qb->executeQuery()->fetchOne();
		};
		Server::get(RoomDirectory::class)->refresh();
		self::assertSame(1, $count());

		$failing = $this->createMock(IManager::class);
		$failing->method('update')->willThrowException(new RuntimeException('DAV unavailable'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');
		(new RoomDirectory($failing, $logger))->refresh();
	}

	public function testUsersGetAReadOnlyCalendarWithTheirReservations(): void {
		$this->book(self::$alice, 'Strategy', '2027-01-11T10:00:00+01:00', ['participants' => [self::$bob->getUID()]]);
		$this->book(self::$alice, 'Planning', '2027-01-12T10:00:00+01:00', []);
		$provider = Server::get(CalendarProvider::class);

		$calendars = $provider->getCalendars('principals/users/' . self::$bob->getUID());
		self::assertCount(1, $calendars);
		$calendar = $calendars[0];
		self::assertSame(CalendarProvider::USER_CALENDAR_URI, $calendar->getUri());
		self::assertSame('interspace-' . CalendarProvider::USER_CALENDAR_URI, $calendar->getKey());
		self::assertSame('Interspace', $calendar->getDisplayName());
		self::assertSame(Constants::PERMISSION_READ, $calendar->getPermissions());
		self::assertFalse($calendar->isDeleted());
		self::assertSame(['Strategy'], $this->summaries($calendar->search('')));

		$alice = $provider->getCalendars('principals/users/' . self::$alice->getUID())[0];
		self::assertSame(['Strategy', 'Planning'], $this->summaries($alice->search('')));
		self::assertSame(['Planning'], $this->summaries($alice->search('plan')));
		self::assertSame(['Planning'], $this->summaries($alice->search('', [], ['timerange' => ['start' => new DateTimeImmutable('2027-01-12T00:00:00Z')]])));
		self::assertSame(['Strategy'], $this->summaries($alice->search('', [], ['timerange' => ['end' => new DateTimeImmutable('2027-01-12T00:00:00Z')]])));
		self::assertSame(['Planning'], $this->summaries($alice->search('', [], [], 1, 1)));
		self::assertSame([], $alice->search('', [], ['types' => ['VTODO']]));

		$uid = $this->value($alice->search('Strategy')[0], 'UID');
		self::assertSame(['Strategy'], $this->summaries($alice->search('', [], ['uid' => $uid])));
		self::assertSame(['Strategy'], $this->summaries($alice->search($uid, ['UID'])));
		self::assertSame([], $alice->search($uid, ['X-FILENAME']));
	}

	public function testRoomPrincipalsGetTheAnonymizedOccupancy(): void {
		$this->book(self::$alice, 'Confidential', '2027-01-11T10:00:00+01:00', []);
		$provider = Server::get(CalendarProvider::class);

		$calendars = $provider->getCalendars('principals/calendar-rooms/' . RoomBackend::BACKEND_ID . '-' . $this->room->getId());
		self::assertCount(1, $calendars);
		self::assertSame('Board room', $calendars[0]->getDisplayName());
		self::assertSame('#0082c9', $calendars[0]->getDisplayColor());
		$events = $calendars[0]->search('');
		self::assertSame([CalendarData::ANONYMOUS_TITLE], $this->summaries($events));
		self::assertSame('20270111T090000Z', $this->value($events[0], 'DTSTART'));
	}

	public function testUnrelatedPrincipalsAndCalendarsGetNothing(): void {
		$provider = Server::get(CalendarProvider::class);
		$roomPrincipal = 'principals/calendar-rooms/' . RoomBackend::BACKEND_ID . '-' . $this->room->getId();

		self::assertSame([], $provider->getCalendars('principals/users/' . self::$alice->getUID(), ['personal']));
		self::assertCount(1, $provider->getCalendars('principals/users/' . self::$alice->getUID(), [CalendarProvider::USER_CALENDAR_URI]));
		self::assertSame([], $provider->getCalendars('principals/users/nobody-' . bin2hex(random_bytes(3))));
		self::assertSame([], $provider->getCalendars($roomPrincipal, [CalendarProvider::USER_CALENDAR_URI]));
		self::assertSame([], $provider->getCalendars('principals/calendar-rooms/' . RoomBackend::BACKEND_ID . '-abc'));
		self::assertSame([], $provider->getCalendars('principals/calendar-rooms/other-backend-1'));
		self::assertSame([], $provider->getCalendars('principals/calendar-resources/' . RoomBackend::BACKEND_ID . '-' . $this->room->getId()));

		$this->room->setResourceStatus(ResourceStatus::Hidden);
		Server::get(BookableResourceMapper::class)->update($this->room);
		self::assertSame([], $provider->getCalendars($roomPrincipal));
	}

	/**
	 * @param array<string, mixed> $extra
	 */
	private function book(IUser $owner, string $title, string $start, array $extra): void {
		$end = (new DateTimeImmutable($start))->modify('+1 hour')->format(DATE_ATOM);
		Server::get(ReservationService::class)->create($owner, ReservationInput::fromArray($extra + [
			'resourceIds' => [$this->room->getId()], 'title' => $title, 'start' => $start, 'end' => $end,
		]));
	}

	/**
	 * @param list<AppCalendarEvent> $events
	 * @return list<string>
	 */
	private function summaries(array $events): array {
		return array_map(fn (AppCalendarEvent $e): string => $this->value($e, 'SUMMARY'), $events);
	}

	private function value(AppCalendarEvent $event, string $name): string {
		$property = $event[$name];
		self::assertInstanceOf(Property::class, $property);
		return (string)$property;
	}
}
