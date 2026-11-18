<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Validation\Rule;

use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Domain\Recurrence\Occurrence;
use OCA\Interspace\Domain\Schedule\GeneratedSlot;
use OCA\Interspace\Domain\Schedule\SlotDefinition;
use OCA\Interspace\Domain\Schedule\SlotGenerator;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ResourceConstraints;
use OCA\Interspace\Domain\Validation\Rule\SlotAlignmentRule;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCA\Interspace\Tests\Unit\Domain\Validation\RequestBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SlotAlignmentRule::class)]
#[UsesClass(ReservationRequest::class)]
#[UsesClass(ResourceConstraints::class)]
#[UsesClass(RuleViolation::class)]
#[UsesClass(Occurrence::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(SlotGenerator::class)]
#[UsesClass(GeneratedSlot::class)]
#[UsesClass(IsoWeekday::class)]
#[UsesClass(ResourceStatus::class)]
final class SlotAlignmentRuleTest extends TestCase {
	/**
	 * Hourly slots 08:00-12:00, lunch 12:00-13:00 not bookable, 13:00-17:00 as one block; 2026-11-21 is a Saturday without slots.
	 */
	private static function layout(): SlotLayout {
		return SlotLayout::fromSlots([
			new SlotDefinition(null, 480, 540),
			new SlotDefinition(null, 540, 600),
			new SlotDefinition(null, 600, 660),
			new SlotDefinition(null, 660, 720),
			new SlotDefinition(null, 720, 780, bookable: false, label: 'Lunch'),
			new SlotDefinition(null, 780, 1020),
			new SlotDefinition(IsoWeekday::Saturday, 600, 660, bookable: false),
		]);
	}

	/**
	 * @return iterable<string, array{string, string, list<string>}>
	 */
	public static function occurrenceProvider(): iterable {
		yield 'single slot' => ['2026-11-20 09:00', '2026-11-20 10:00', []];
		yield 'several contiguous slots' => ['2026-11-20 08:00', '2026-11-20 12:00', []];
		yield 'long slot' => ['2026-11-20 13:00', '2026-11-20 17:00', []];
		yield 'starts inside a slot' => ['2026-11-20 09:30', '2026-11-20 10:00', [SlotAlignmentRule::CODE_NOT_ALIGNED]];
		yield 'ends inside a slot' => ['2026-11-20 09:00', '2026-11-20 09:30', [SlotAlignmentRule::CODE_NOT_ALIGNED]];
		yield 'ends inside a long slot' => ['2026-11-20 13:00', '2026-11-20 14:00', [SlotAlignmentRule::CODE_NOT_ALIGNED]];
		yield 'covers the blocked lunch slot' => ['2026-11-20 11:00', '2026-11-20 14:00', [SlotAlignmentRule::CODE_NOT_ALIGNED]];
		yield 'covers lunch up to the end of the long slot' => ['2026-11-20 11:00', '2026-11-20 17:00', [SlotAlignmentRule::CODE_NOT_BOOKABLE]];
		yield 'only the blocked slot' => ['2026-11-20 12:00', '2026-11-20 13:00', [SlotAlignmentRule::CODE_NOT_BOOKABLE]];
		yield 'outside opening hours' => ['2026-11-20 18:00', '2026-11-20 19:00', [SlotAlignmentRule::CODE_NOT_ALIGNED]];
		yield 'weekday override without bookable slots' => ['2026-11-21 10:00', '2026-11-21 11:00', [SlotAlignmentRule::CODE_NOT_BOOKABLE]];
		yield 'gap between days' => ['2026-11-20 16:00', '2026-11-23 09:00', [SlotAlignmentRule::CODE_NOT_ALIGNED]];
	}

	/**
	 * @param list<string> $expectedCodes
	 */
	#[DataProvider('occurrenceProvider')]
	public function testOccurrenceMustCoverContiguousBookableSlots(string $start, string $end, array $expectedCodes): void {
		$request = RequestBuilder::at($start, $end)->layout(self::layout())->rules(['allowMultiDay' => true])->build();

		$violations = (new SlotAlignmentRule())->check($request);

		self::assertSame($expectedCodes, array_map(static fn (RuleViolation $v): string => $v->code, $violations));
	}

	public function testMultiDayReservationAcrossAllDaySlots(): void {
		$allDay = SlotLayout::fromSlots([new SlotDefinition(null, 0, SlotDefinition::MINUTES_PER_DAY)]);
		$request = RequestBuilder::at('2026-11-20 00:00', '2026-11-23 00:00')->layout($allDay)->build();

		self::assertSame([], (new SlotAlignmentRule())->check($request));
	}

	public function testViolationNamesResourceAndFirstOffendingOccurrence(): void {
		$request = RequestBuilder::at('2026-11-20 09:00', '2026-11-20 10:00')->occurrence('2026-11-27 09:30', '2026-11-27 10:00')->layout(self::layout())->build();

		$violations = (new SlotAlignmentRule())->check($request);

		self::assertCount(1, $violations);
		self::assertSame(RequestBuilder::RESOURCE_ID, $violations[0]->resourceId);
		self::assertEquals(RequestBuilder::time('2026-11-27 09:30'), $violations[0]->occurrenceStart);
	}
}
