<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Dashboard;

use OCA\Interspace\Dashboard\UpcomingReservationsWidget;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\Participant;
use OCA\Interspace\Db\ParticipantMapper;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Db\ReservationSeries;
use OCA\Interspace\Db\ReservationSeriesMapper;
use OCA\Interspace\Db\SeriesResourceMapper;
use OCA\Interspace\Domain\Enum\ParticipantRole;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Service\UpcomingReservation;
use OCA\Interspace\Service\UpcomingReservationService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Dashboard\IManager as IDashboardManager;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\IDateTimeFormatter;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(UpcomingReservationsWidget::class)]
#[CoversClass(UpcomingReservationService::class)]
#[CoversClass(UpcomingReservation::class)]
#[CoversClass(ReservationMapper::class)]
#[CoversClass(SeriesResourceMapper::class)]
#[UsesClass(ReservationStatus::class)]
final class UpcomingReservationsWidgetTest extends DatabaseTestCase {
	/** 2027-01-11 10:00 Europe/Berlin */
	private const NOW = 1_799_658_000;
	private const HOUR = 3_600;
	private const DAY = 86_400;
	private const USER = 'widget-user';

	private BookableResource $room;
	private BookableResource $desk;
	private UpcomingReservationsWidget $widget;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$schedule = $this->fixtures->schedule();
		$this->room = $this->fixtures->resource($schedule, 'Board room');
		$this->desk = $this->fixtures->resource($schedule, 'Desk');

		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$service = new UpcomingReservationService(
			Server::get(ReservationMapper::class),
			Server::get(ReservationSeriesMapper::class),
			Server::get(SeriesResourceMapper::class),
			Server::get(BookableResourceMapper::class),
			$time,
		);
		$this->widget = new UpcomingReservationsWidget(
			Server::get(IFactory::class)->get('interspace', 'en'),
			Server::get(IURLGenerator::class),
			Server::get(IDateTimeFormatter::class),
			$service,
		);
	}

	public function testListsTheUsersNextReservationsSoonestFirst(): void {
		$running = $this->series('Running', [$this->room], [[self::NOW - self::HOUR, self::NOW + self::HOUR]]);
		$later = $this->series('Later', [$this->room, $this->desk], [[self::NOW + 2 * self::DAY, self::NOW + 2 * self::DAY + self::HOUR]]);
		$pending = $this->series('Pending', [$this->desk], [[self::NOW + self::DAY, self::NOW + self::DAY + self::HOUR]], ReservationStatus::Pending);
		$this->series('Over', [$this->room], [[self::NOW - 2 * self::HOUR, self::NOW]]);
		$this->series('Rejected', [$this->room], [[self::NOW + self::DAY, self::NOW + self::DAY + self::HOUR]], ReservationStatus::Rejected);
		$this->series('Somebody else', [$this->room], [[self::NOW + self::DAY, self::NOW + self::DAY + self::HOUR]], owner: 'someone-else');
		$invited = $this->series('Invited', [$this->room], [[self::NOW + 3 * self::DAY, self::NOW + 3 * self::DAY + self::HOUR]], owner: 'someone-else');
		$this->participant($invited, self::USER, ParticipantRole::Invitee);
		$this->participant($invited, 'third', ParticipantRole::Participant);
		$guest = $this->series('Guest only', [$this->room], [[self::NOW + 4 * self::DAY, self::NOW + 4 * self::DAY + self::HOUR]], owner: 'someone-else');
		$this->participant($guest, 'third', ParticipantRole::Participant);

		$items = $this->widget->getItemsV2(self::USER)->getItems();

		self::assertSame(['Running', 'Pending', 'Later', 'Invited'], array_map(static fn (WidgetItem $i): string => $i->getTitle(), $items));
		self::assertStringContainsString('Board room', $items[0]->getSubtitle());
		self::assertStringContainsString('Desk · Waiting for approval', $items[1]->getSubtitle());
		self::assertStringContainsString('Board room, Desk', $items[2]->getSubtitle());
		self::assertStringNotContainsString('approval', $items[2]->getSubtitle());
		self::assertStringContainsString(' – ', $items[0]->getSubtitle());
		self::assertSame($this->firstReservationId($running), (int)$items[0]->getSinceId());
		self::assertSame($this->firstReservationId($pending), (int)$items[1]->getSinceId());
		self::assertSame($this->firstReservationId($later), (int)$items[2]->getSinceId());
		self::assertStringEndsWith('/apps/interspace/', $items[0]->getLink());
		self::assertStringEndsWith('/img/app-dark.svg', $items[0]->getIconUrl());
	}

	public function testLimitsTheNumberOfItems(): void {
		$this->series('Daily', [$this->room], array_map(
			static fn (int $day): array => [self::NOW + $day * self::DAY, self::NOW + $day * self::DAY + self::HOUR],
			range(1, 40),
		));

		self::assertCount(7, $this->widget->getItemsV2(self::USER)->getItems());
		self::assertCount(2, $this->widget->getItemsV2(self::USER, null, 2)->getItems());
		self::assertCount(1, $this->widget->getItemsV2(self::USER, null, 0)->getItems());
		self::assertCount(25, $this->widget->getItemsV2(self::USER, null, 100)->getItems());
	}

	public function testSaysSoWhenNothingIsComing(): void {
		$items = $this->widget->getItemsV2(self::USER);

		self::assertSame([], $items->getItems());
		self::assertSame('No upcoming reservations', $items->getEmptyContentMessage());
	}

	public function testDescribesItself(): void {
		self::assertSame('interspace-upcoming', $this->widget->getId());
		self::assertSame('Upcoming reservations', $this->widget->getTitle());
		self::assertSame(20, $this->widget->getOrder());
		self::assertSame('icon-calendar-dark', $this->widget->getIconClass());
		self::assertStringEndsWith('/img/app-dark.svg', $this->widget->getIconUrl());
		self::assertStringEndsWith('/apps/interspace/', (string)$this->widget->getUrl());
		self::assertSame(300, $this->widget->getReloadInterval());
		$buttons = $this->widget->getWidgetButtons(self::USER);
		self::assertCount(1, $buttons);
		self::assertSame(WidgetButton::TYPE_MORE, $buttons[0]->getType());
		self::assertSame('Open Interspace', $buttons[0]->getText());
		$this->widget->load();
	}

	public function testIsRegisteredOnTheDashboard(): void {
		self::assertArrayHasKey(UpcomingReservationsWidget::ID, Server::get(IDashboardManager::class)->getWidgets());
	}

	/**
	 * @param list<BookableResource> $resources
	 * @param list<array{int, int}> $intervals
	 */
	private function series(string $title, array $resources, array $intervals, ReservationStatus $status = ReservationStatus::Approved, string $owner = self::USER): ReservationSeries {
		$series = $this->fixtures->series($resources, $intervals, $status);
		$series->setTitle($title);
		$series->setOwnerUid($owner);
		return Server::get(ReservationSeriesMapper::class)->update($series);
	}

	private function participant(ReservationSeries $series, string $userId, ParticipantRole $role): void {
		$participant = new Participant();
		$participant->setSeriesId($series->getId());
		$participant->setUserId($userId);
		$participant->setParticipantRole($role);
		Server::get(ParticipantMapper::class)->insert($participant);
	}

	private function firstReservationId(ReservationSeries $series): int {
		$first = Server::get(ReservationMapper::class)->findBySeries($series->getId())[0] ?? null;
		self::assertNotNull($first);
		return $first->getId();
	}
}
