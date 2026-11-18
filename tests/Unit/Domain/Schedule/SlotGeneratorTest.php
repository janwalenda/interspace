<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Schedule;

use DateTimeZone;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Schedule\GeneratedSlot;
use OCA\Interspace\Domain\Schedule\InvalidSlotLayoutException;
use OCA\Interspace\Domain\Schedule\SlotDefinition;
use OCA\Interspace\Domain\Schedule\SlotGenerator;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SlotGenerator::class)]
#[CoversClass(GeneratedSlot::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(IsoWeekday::class)]
final class SlotGeneratorTest extends TestCase {
	private DateTimeZone $berlin;

	#[\Override]
	protected function setUp(): void {
		$this->berlin = new DateTimeZone('Europe/Berlin');
	}

	public function testGeneratesSlotsPerDayWithWeekdayOverrides(): void {
		$layout = SlotLayout::fromSlots([
			new SlotDefinition(null, 480, 720, label: 'Morning'),
			new SlotDefinition(IsoWeekday::Saturday, 600, 660, bookable: false),
		]);

		// 2026-11-20 is a Friday.
		$slots = (new SlotGenerator())->generate($layout, $this->berlin, '2026-11-20', 3);

		self::assertSame([
			'2026-11-20T08:00:00+01:00 2026-11-20T12:00:00+01:00 bookable Morning',
			'2026-11-21T10:00:00+01:00 2026-11-21T11:00:00+01:00 blocked -',
			'2026-11-22T08:00:00+01:00 2026-11-22T12:00:00+01:00 bookable Morning',
		], array_map($this->describe(...), $slots));
	}

	public function testSlotUntilMidnightEndsOnTheNextDay(): void {
		$layout = SlotLayout::fromSlots([new SlotDefinition(null, 1320, SlotDefinition::MINUTES_PER_DAY)]);

		$slots = (new SlotGenerator())->generate($layout, $this->berlin, '2026-12-31', 1);

		self::assertSame(['2026-12-31T22:00:00+01:00 2027-01-01T00:00:00+01:00 bookable -'], array_map($this->describe(...), $slots));
	}

	public function testSlotInsideTheSpringForwardGapIsSkipped(): void {
		// On 2027-03-28 Berlin clocks jump from 02:00 to 03:00.
		$layout = SlotLayout::fromSlots([new SlotDefinition(null, 120, 180), new SlotDefinition(null, 180, 240)]);

		$slots = (new SlotGenerator())->generate($layout, $this->berlin, '2027-03-28', 1);

		self::assertSame(['2027-03-28T03:00:00+02:00 2027-03-28T04:00:00+02:00 bookable -'], array_map($this->describe(...), $slots));
	}

	public function testSlotsAfterFallBackUseTheNewOffset(): void {
		// On 2026-10-25 Berlin switches from UTC+2 to UTC+1.
		$layout = SlotLayout::fromSlots([new SlotDefinition(null, 600, 660)]);

		$slots = (new SlotGenerator())->generate($layout, $this->berlin, '2026-10-24', 2);

		self::assertSame([
			'2026-10-24T10:00:00+02:00 2026-10-24T11:00:00+02:00 bookable -',
			'2026-10-25T10:00:00+01:00 2026-10-25T11:00:00+01:00 bookable -',
		], array_map($this->describe(...), $slots));
	}

	/**
	 * @return iterable<string, array{string, int}>
	 */
	public static function invalidRangeProvider(): iterable {
		yield 'zero days' => ['2026-11-20', 0];
		yield 'too many days' => ['2026-11-20', SlotGenerator::MAX_DAYS + 1];
		yield 'impossible date' => ['2026-02-30', 1];
		yield 'wrong format' => ['20.11.2026', 1];
	}

	#[DataProvider('invalidRangeProvider')]
	public function testInvalidRangesAreRejected(string $firstDay, int $days): void {
		$this->expectException(InvalidSlotLayoutException::class);
		(new SlotGenerator())->generate(SlotLayout::fromSlots([new SlotDefinition(null, 0, 60)]), $this->berlin, $firstDay, $days);
	}

	private function describe(GeneratedSlot $slot): string {
		return $slot->start->format(DATE_ATOM) . ' ' . $slot->end->format(DATE_ATOM) . ' '
			. ($slot->bookable ? 'bookable' : 'blocked') . ' ' . ($slot->label ?? '-');
	}
}
