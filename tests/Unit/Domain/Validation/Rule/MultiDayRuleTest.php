<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Validation\Rule;

use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Domain\Recurrence\Occurrence;
use OCA\Interspace\Domain\Schedule\SlotDefinition;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use OCA\Interspace\Domain\Validation\ExistingBooking;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ResourceConstraints;
use OCA\Interspace\Domain\Validation\Rule\MultiDayRule;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCA\Interspace\Tests\Unit\Domain\Validation\RequestBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MultiDayRule::class)]
#[UsesClass(ReservationRequest::class)]
#[UsesClass(ResourceConstraints::class)]
#[UsesClass(RuleViolation::class)]
#[UsesClass(Occurrence::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(ResourceStatus::class)]
#[UsesClass(ExistingBooking::class)]
final class MultiDayRuleTest extends TestCase {
	/**
	 * @return iterable<string, array{RequestBuilder, list<string>}>
	 */
	public static function requestProvider(): iterable {
		yield 'same day' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 23:00'), []];
		yield 'ends at midnight' => [RequestBuilder::at('2026-11-21 22:00', '2026-11-22 00:00'), []];
		yield 'crosses midnight' => [RequestBuilder::at('2026-11-21 22:00', '2026-11-22 00:01'), [MultiDayRule::CODE]];
		yield 'multi-day allowed' => [RequestBuilder::at('2026-11-21 22:00', '2026-11-23 10:00')->rules(['allowMultiDay' => true]), []];
		yield 'local day counts, not UTC' => [RequestBuilder::at('2026-11-21 00:30', '2026-11-21 02:00'), []];
	}

	/**
	 * @param list<string> $expectedCodes
	 */
	#[DataProvider('requestProvider')]
	public function testCheck(RequestBuilder $builder, array $expectedCodes): void {
		$violations = (new MultiDayRule())->check($builder->build());

		self::assertSame($expectedCodes, array_map(static fn (RuleViolation $v): string => $v->code, $violations));
		foreach ($violations as $violation) {
			self::assertNotSame('', $violation->message);
		}
	}
}
