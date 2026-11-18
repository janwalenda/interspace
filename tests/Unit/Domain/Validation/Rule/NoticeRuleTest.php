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
use OCA\Interspace\Domain\Validation\Rule\NoticeRule;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCA\Interspace\Tests\Unit\Domain\Validation\RequestBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NoticeRule::class)]
#[UsesClass(ReservationRequest::class)]
#[UsesClass(ResourceConstraints::class)]
#[UsesClass(RuleViolation::class)]
#[UsesClass(Occurrence::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(ResourceStatus::class)]
#[UsesClass(ExistingBooking::class)]
final class NoticeRuleTest extends TestCase {
	/**
	 * @return iterable<string, array{RequestBuilder, list<string>}>
	 */
	public static function requestProvider(): iterable {
		yield 'no limits' => [RequestBuilder::at('2026-11-20 08:05', '2026-11-20 09:00'), []];
		yield 'exactly the minimum notice' => [RequestBuilder::at('2026-11-20 09:00', '2026-11-20 10:00')->rules(['minNotice' => 60]), []];
		yield 'below the minimum notice' => [RequestBuilder::at('2026-11-20 08:59', '2026-11-20 10:00')->rules(['minNotice' => 60]), [NoticeRule::CODE_TOO_SHORT]];
		yield 'exactly the maximum notice' => [RequestBuilder::at('2026-11-21 08:00', '2026-11-21 09:00')->rules(['maxNotice' => 1440]), []];
		yield 'beyond the maximum notice' => [RequestBuilder::at('2026-11-21 08:01', '2026-11-21 09:00')->rules(['maxNotice' => 1440]), [NoticeRule::CODE_TOO_LONG]];
		yield 'a later occurrence beyond the maximum, reported once' => [RequestBuilder::at('2026-11-20 10:00', '2026-11-20 11:00')->occurrence('2026-11-22 10:00', '2026-11-22 11:00')->occurrence('2026-11-23 10:00', '2026-11-23 11:00')->rules(['maxNotice' => 1440]), [NoticeRule::CODE_TOO_LONG]];
		yield 'both limits broken by different occurrences' => [RequestBuilder::at('2026-11-20 08:30', '2026-11-20 09:00')->occurrence('2026-11-30 08:30', '2026-11-30 09:00')->rules(['minNotice' => 60, 'maxNotice' => 1440]), [NoticeRule::CODE_TOO_SHORT, NoticeRule::CODE_TOO_LONG]];
	}

	/**
	 * @param list<string> $expectedCodes
	 */
	#[DataProvider('requestProvider')]
	public function testCheck(RequestBuilder $builder, array $expectedCodes): void {
		$violations = (new NoticeRule())->check($builder->build());

		self::assertSame($expectedCodes, array_map(static fn (RuleViolation $v): string => $v->code, $violations));
		foreach ($violations as $violation) {
			self::assertNotSame('', $violation->message);
		}
	}
}
