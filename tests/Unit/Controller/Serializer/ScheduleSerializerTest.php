<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Controller\Serializer;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Interspace\Controller\Serializer\ScheduleSerializer;
use OCA\Interspace\Db\Schedule;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Schedule\GeneratedSlot;
use OCA\Interspace\Domain\Schedule\SlotDefinition;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ScheduleSerializer::class)]
#[UsesClass(Schedule::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(GeneratedSlot::class)]
#[UsesClass(IsoWeekday::class)]
final class ScheduleSerializerTest extends TestCase {
	public function testDetailsContainScheduleAndSlots(): void {
		$schedule = Schedule::fromRow(['id' => '4', 'name' => 'Main', 'description' => 'HQ', 'timezone' => 'Europe/Berlin', 'week_start' => '1', 'days_visible' => '5']);
		$layout = SlotLayout::fromSlots([new SlotDefinition(IsoWeekday::Monday, 480, 720, false, 'Morning')]);

		self::assertSame([
			'id' => 4,
			'areaId' => null,
			'name' => 'Main',
			'description' => 'HQ',
			'timezone' => 'Europe/Berlin',
			'weekStart' => 1,
			'daysVisible' => 5,
			'slots' => [['weekday' => 1, 'startMinute' => 480, 'endMinute' => 720, 'bookable' => false, 'label' => 'Morning']],
		], (new ScheduleSerializer())->details($schedule, $layout));
	}

	public function testGeneratedSlotsUseIsoTimesWithOffset(): void {
		$tz = new DateTimeZone('Europe/Berlin');
		$slot = new GeneratedSlot(new DateTimeImmutable('2026-11-20 08:00', $tz), new DateTimeImmutable('2026-11-20 09:00', $tz), true, null);

		self::assertSame(
			['start' => '2026-11-20T08:00:00+01:00', 'end' => '2026-11-20T09:00:00+01:00', 'bookable' => true, 'label' => null],
			(new ScheduleSerializer())->generatedSlot($slot),
		);
	}
}
