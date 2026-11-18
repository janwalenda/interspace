<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Schedule;

use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Schedule\InvalidSlotLayoutException;
use OCA\Interspace\Domain\Schedule\SlotDefinition;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SlotDefinition::class)]
#[CoversClass(SlotLayout::class)]
#[CoversClass(InvalidSlotLayoutException::class)]
final class SlotLayoutTest extends TestCase {
	/**
	 * @return iterable<string, array{int, int, string|null}>
	 */
	public static function invalidSlotProvider(): iterable {
		yield 'negative start' => [-1, 60, null];
		yield 'end after midnight' => [0, SlotDefinition::MINUTES_PER_DAY + 1, null];
		yield 'empty' => [60, 60, null];
		yield 'reversed' => [120, 60, null];
		yield 'label too long' => [0, 60, str_repeat('x', SlotDefinition::MAX_LABEL_LENGTH + 1)];
	}

	#[DataProvider('invalidSlotProvider')]
	public function testInvalidSlotsAreRejected(int $start, int $end, ?string $label): void {
		$this->expectException(InvalidSlotLayoutException::class);
		new SlotDefinition(null, $start, $end, true, $label);
	}

	public function testWholeDaySlotIsValid(): void {
		$slot = new SlotDefinition(null, 0, SlotDefinition::MINUTES_PER_DAY);

		self::assertTrue($slot->bookable);
		self::assertNull($slot->label);
	}

	public function testOverlapUsesHalfOpenIntervals(): void {
		$morning = new SlotDefinition(null, 480, 720);

		self::assertTrue($morning->overlaps(new SlotDefinition(null, 600, 780)));
		self::assertTrue($morning->overlaps(new SlotDefinition(null, 420, 900)));
		self::assertFalse($morning->overlaps(new SlotDefinition(null, 720, 780)));
		self::assertFalse($morning->overlaps(new SlotDefinition(null, 420, 480)));
	}

	public function testWeekdaySlotsReplaceEveryDaySlots(): void {
		$layout = SlotLayout::fromSlots([
			new SlotDefinition(null, 780, 1020),
			new SlotDefinition(IsoWeekday::Saturday, 600, 720, label: 'Saturday'),
			new SlotDefinition(null, 480, 720),
		]);

		self::assertSame([[480, 720], [780, 1020]], $this->minutes($layout->slotsFor(IsoWeekday::Monday)));
		self::assertSame([[600, 720]], $this->minutes($layout->slotsFor(IsoWeekday::Saturday)));
	}

	public function testDayWithoutSlotsHasNone(): void {
		$layout = SlotLayout::fromSlots([new SlotDefinition(IsoWeekday::Monday, 480, 720)]);

		self::assertSame([], $layout->slotsFor(IsoWeekday::Tuesday));
	}

	public function testOverlappingSlotsOnTheSameDayAreRejected(): void {
		$this->expectException(InvalidSlotLayoutException::class);
		$this->expectExceptionMessage('Friday');

		SlotLayout::fromSlots([
			new SlotDefinition(IsoWeekday::Friday, 480, 720),
			new SlotDefinition(IsoWeekday::Friday, 700, 800),
		]);
	}

	public function testSlotsOfDifferentDaysMayOverlapInTime(): void {
		$layout = SlotLayout::fromSlots([
			new SlotDefinition(IsoWeekday::Monday, 480, 720),
			new SlotDefinition(IsoWeekday::Tuesday, 480, 720),
		]);

		self::assertCount(2, $layout->slots);
	}

	/**
	 * @param list<SlotDefinition> $slots
	 * @return list<array{int, int}>
	 */
	private function minutes(array $slots): array {
		return array_map(static fn (SlotDefinition $s): array => [$s->startMinute, $s->endMinute], $slots);
	}
}
