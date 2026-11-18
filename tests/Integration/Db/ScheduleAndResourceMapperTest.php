<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Db;

use OCA\Interspace\Db\BaseMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\ResourceGroup;
use OCA\Interspace\Db\ResourceGroupMapper;
use OCA\Interspace\Db\ResourceType;
use OCA\Interspace\Db\ResourceTypeMapper;
use OCA\Interspace\Db\Schedule;
use OCA\Interspace\Db\ScheduleMapper;
use OCA\Interspace\Db\Slot;
use OCA\Interspace\Db\SlotMapper;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(BaseMapper::class)]
#[CoversClass(ScheduleMapper::class)]
#[CoversClass(SlotMapper::class)]
#[CoversClass(BookableResourceMapper::class)]
#[CoversClass(ResourceTypeMapper::class)]
#[CoversClass(ResourceGroupMapper::class)]
final class ScheduleAndResourceMapperTest extends DatabaseTestCase {
	public function testScheduleRoundTripAndOrdering(): void {
		$mapper = Server::get(ScheduleMapper::class);
		$zeta = $this->fixtures->schedule('Zeta');
		$alpha = $this->fixtures->schedule('Alpha');

		$loaded = $mapper->findById($alpha->getId());
		self::assertSame('Alpha', $loaded->getName());
		self::assertSame('Europe/Berlin', $loaded->getTimezone());

		$ids = array_map(static fn (Schedule $s): int => $s->getId(), $mapper->findAll());
		self::assertLessThan(array_search($zeta->getId(), $ids, true), array_search($alpha->getId(), $ids, true));
	}

	public function testFindByIdThrowsForUnknownId(): void {
		$this->expectException(DoesNotExistException::class);
		Server::get(ScheduleMapper::class)->findById(PHP_INT_MAX);
	}

	public function testSlotsAreOrderedWithEveryDaySlotsFirst(): void {
		$mapper = Server::get(SlotMapper::class);
		$schedule = $this->fixtures->schedule();
		$monday = $this->slot($schedule, IsoWeekday::Monday, 600);
		$everyDayLate = $this->slot($schedule, null, 720);
		$everyDayEarly = $this->slot($schedule, null, 480);
		$other = $this->slot($this->fixtures->schedule('Other'), null, 480);

		$ids = array_map(static fn (Slot $s): int => $s->getId(), $mapper->findBySchedule($schedule->getId()));
		self::assertSame([$everyDayEarly->getId(), $everyDayLate->getId(), $monday->getId()], $ids);

		self::assertSame(3, $mapper->deleteBySchedule($schedule->getId()));
		self::assertSame([], $mapper->findBySchedule($schedule->getId()));
		self::assertCount(1, $mapper->findBySchedule($other->getScheduleId()));
	}

	public function testResourcesHiddenOnlyWhenRequested(): void {
		$mapper = Server::get(BookableResourceMapper::class);
		$schedule = $this->fixtures->schedule();
		$visible = $this->fixtures->resource($schedule, 'Visible');
		$hidden = $this->fixtures->resource($schedule, 'Hidden', ResourceStatus::Hidden);
		$unavailable = $this->fixtures->resource($schedule, 'Unavailable', ResourceStatus::Unavailable);

		$publicIds = array_map(static fn (BookableResource $r): int => $r->getId(), $mapper->findAll());
		self::assertContains($visible->getId(), $publicIds);
		self::assertContains($unavailable->getId(), $publicIds);
		self::assertNotContains($hidden->getId(), $publicIds);

		$allIds = array_map(static fn (BookableResource $r): int => $r->getId(), $mapper->findAll(includeHidden: true));
		self::assertContains($hidden->getId(), $allIds);
	}

	public function testResourcesBySchedulePersistsBookingRules(): void {
		$mapper = Server::get(BookableResourceMapper::class);
		$schedule = $this->fixtures->schedule();
		$resource = $this->fixtures->resource($schedule, 'Room');
		$resource->setMinDuration(30);
		$resource->setBufferTime(15);
		$resource->setRequiresApproval(true);
		$mapper->update($resource);
		$this->fixtures->resource($this->fixtures->schedule('Other'), 'Elsewhere');

		$found = $mapper->findBySchedule($schedule->getId());
		self::assertCount(1, $found);
		self::assertSame(30, $found[0]->getMinDuration());
		self::assertSame(15, $found[0]->getBufferTime());
		self::assertTrue($found[0]->getRequiresApproval());
		self::assertNull($found[0]->getMaxDuration());
	}

	public function testResourcesByIds(): void {
		$mapper = Server::get(BookableResourceMapper::class);
		$schedule = $this->fixtures->schedule();
		$a = $this->fixtures->resource($schedule, 'A');
		$this->fixtures->resource($schedule, 'B');
		$c = $this->fixtures->resource($schedule, 'C');

		self::assertSame([$a->getId(), $c->getId()], array_map(static fn (BookableResource $r): int => $r->getId(), $mapper->findByIds([$c->getId(), $a->getId()])));
		self::assertSame([], $mapper->findByIds([]));
	}

	public function testResourceTypesAndGroupsAreOrderedByName(): void {
		$types = Server::get(ResourceTypeMapper::class);
		$room = new ResourceType();
		$room->setName('Zz room');
		$types->insert($room);
		$car = new ResourceType();
		$car->setName('Aa car');
		$types->insert($car);
		$typeNames = array_map(static fn (ResourceType $t): string => $t->getName(), $types->findAll());
		self::assertLessThan(array_search('Zz room', $typeNames, true), array_search('Aa car', $typeNames, true));

		$groups = Server::get(ResourceGroupMapper::class);
		$building = new ResourceGroup();
		$building->setName('Building');
		$building = $groups->insert($building);
		$floor = new ResourceGroup();
		$floor->setName('Annex floor');
		$floor->setParentId($building->getId());
		$groups->insert($floor);
		$loaded = array_values(array_filter($groups->findAll(), static fn (ResourceGroup $g): bool => $g->getName() === 'Annex floor'));
		self::assertCount(1, $loaded);
		self::assertSame($building->getId(), $loaded[0]->getParentId());
	}

	private function slot(Schedule $schedule, ?IsoWeekday $weekday, int $startMinute): Slot {
		$slot = new Slot();
		$slot->setScheduleId($schedule->getId());
		$slot->setIsoWeekday($weekday);
		$slot->setStartMinute($startMinute);
		$slot->setEndMinute($startMinute + 60);
		return Server::get(SlotMapper::class)->insert($slot);
	}
}
