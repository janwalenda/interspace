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
use OCA\Interspace\Domain\Validation\ExistingBlackout;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ResourceConstraints;
use OCA\Interspace\Domain\Validation\Rule\BlackoutRule;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCA\Interspace\Tests\Unit\Domain\Validation\RequestBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BlackoutRule::class)]
#[CoversClass(ExistingBlackout::class)]
#[UsesClass(ReservationRequest::class)]
#[UsesClass(ResourceConstraints::class)]
#[UsesClass(RuleViolation::class)]
#[UsesClass(Occurrence::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(ResourceStatus::class)]
final class BlackoutRuleTest extends TestCase {
	/**
	 * @return iterable<string, array{RequestBuilder, int}>
	 */
	public static function requestProvider(): iterable {
		yield 'no blackout' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00'), 0];
		yield 'inside' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->blackout('2026-11-21 08:00', '2026-11-21 18:00'), 1];
		yield 'partly covered' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->blackout('2026-11-21 10:45', '2026-11-21 12:00'), 1];
		yield 'touching' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->blackout('2026-11-21 08:00', '2026-11-21 10:00')->blackout('2026-11-21 11:00', '2026-11-21 12:00'), 0];
		yield 'other resource' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->blackout('2026-11-21 08:00', '2026-11-21 18:00', 'Other', RequestBuilder::RESOURCE_ID + 1), 0];
		yield 'every covered occurrence' => [
			RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->occurrence('2026-11-22 10:00', '2026-11-22 11:00')->occurrence('2026-11-23 10:00', '2026-11-23 11:00')
				->blackout('2026-11-21 00:00', '2026-11-22 00:00')->blackout('2026-11-23 09:00', '2026-11-23 10:30'),
			2,
		];
	}

	#[DataProvider('requestProvider')]
	public function testCheck(RequestBuilder $builder, int $expected): void {
		$violations = (new BlackoutRule())->check($builder->build());

		self::assertCount($expected, $violations);
		foreach ($violations as $violation) {
			self::assertSame(BlackoutRule::CODE, $violation->code);
			self::assertSame(RequestBuilder::RESOURCE_ID, $violation->resourceId);
			self::assertNotNull($violation->occurrenceStart);
		}
	}

	public function testViolationNamesTheBlackout(): void {
		$violations = (new BlackoutRule())->check(RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->blackout('2026-11-21 08:00', '2026-11-21 18:00', 'Floor cleaning')->build());

		self::assertSame(['title' => 'Floor cleaning'], $violations[0]->parameters ?? null);
		self::assertSame('Room A is not available: Floor cleaning', $violations[0]->message);
	}
}
