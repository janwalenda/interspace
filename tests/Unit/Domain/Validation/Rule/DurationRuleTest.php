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
use OCA\Interspace\Domain\Validation\Rule\DurationRule;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCA\Interspace\Tests\Unit\Domain\Validation\RequestBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DurationRule::class)]
#[UsesClass(ReservationRequest::class)]
#[UsesClass(ResourceConstraints::class)]
#[UsesClass(RuleViolation::class)]
#[UsesClass(Occurrence::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(ResourceStatus::class)]
#[UsesClass(ExistingBooking::class)]
final class DurationRuleTest extends TestCase {
	/**
	 * @return iterable<string, array{RequestBuilder, list<string>}>
	 */
	public static function requestProvider(): iterable {
		yield 'no limits' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 18:00'), []];
		yield 'exactly the minimum' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 10:30')->rules(['minDuration' => 30]), []];
		yield 'too short' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 10:29')->rules(['minDuration' => 30]), [DurationRule::CODE_TOO_SHORT]];
		yield 'exactly the maximum' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 12:00')->rules(['maxDuration' => 120]), []];
		yield 'too long' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 12:01')->rules(['maxDuration' => 120]), [DurationRule::CODE_TOO_LONG]];
		yield 'real duration across the DST change counts' => [RequestBuilder::at('2026-10-25 01:00', '2026-10-25 04:00')->rules(['maxDuration' => 180]), [DurationRule::CODE_TOO_LONG]];
	}

	/**
	 * @param list<string> $expectedCodes
	 */
	#[DataProvider('requestProvider')]
	public function testCheck(RequestBuilder $builder, array $expectedCodes): void {
		$violations = (new DurationRule())->check($builder->build());

		self::assertSame($expectedCodes, array_map(static fn (RuleViolation $v): string => $v->code, $violations));
		foreach ($violations as $violation) {
			self::assertNotSame('', $violation->message);
		}
	}
}
