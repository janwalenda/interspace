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
use OCA\Interspace\Domain\Validation\Rule\NotInPastRule;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCA\Interspace\Tests\Unit\Domain\Validation\RequestBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NotInPastRule::class)]
#[UsesClass(ReservationRequest::class)]
#[UsesClass(ResourceConstraints::class)]
#[UsesClass(RuleViolation::class)]
#[UsesClass(Occurrence::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(ResourceStatus::class)]
#[UsesClass(ExistingBooking::class)]
final class NotInPastRuleTest extends TestCase {
	/**
	 * @return iterable<string, array{RequestBuilder, list<string>}>
	 */
	public static function requestProvider(): iterable {
		yield 'future' => [RequestBuilder::at('2026-11-20 09:00', '2026-11-20 10:00'), []];
		yield 'starts now' => [RequestBuilder::at(RequestBuilder::NOW, '2026-11-20 09:00'), []];
		yield 'started a minute ago' => [RequestBuilder::at('2026-11-20 07:59', '2026-11-20 09:00'), [NotInPastRule::CODE]];
		yield 'one past occurrence is reported once' => [RequestBuilder::at('2026-11-19 10:00', '2026-11-19 11:00')->occurrence('2026-11-18 10:00', '2026-11-18 11:00'), [NotInPastRule::CODE]];
	}

	/**
	 * @param list<string> $expectedCodes
	 */
	#[DataProvider('requestProvider')]
	public function testCheck(RequestBuilder $builder, array $expectedCodes): void {
		$violations = (new NotInPastRule())->check($builder->build());

		self::assertSame($expectedCodes, array_map(static fn (RuleViolation $v): string => $v->code, $violations));
		foreach ($violations as $violation) {
			self::assertNotSame('', $violation->message);
		}
	}
}
