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
use OCA\Interspace\Domain\Validation\Rule\ConflictRule;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCA\Interspace\Tests\Unit\Domain\Validation\RequestBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConflictRule::class)]
#[UsesClass(ReservationRequest::class)]
#[UsesClass(ResourceConstraints::class)]
#[UsesClass(RuleViolation::class)]
#[UsesClass(Occurrence::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(ResourceStatus::class)]
#[UsesClass(ExistingBooking::class)]
final class ConflictRuleTest extends TestCase {
	/**
	 * @return iterable<string, array{RequestBuilder, list<string>}>
	 */
	public static function requestProvider(): iterable {
		yield 'free' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00'), []];
		yield 'overlapping booking' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->booked('2026-11-21 10:30', '2026-11-21 11:30'), [ConflictRule::CODE]];
		yield 'touching bookings' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->booked('2026-11-21 09:00', '2026-11-21 10:00')->booked('2026-11-21 11:00', '2026-11-21 12:00'), []];
		yield 'buffer after a booking' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->booked('2026-11-21 09:00', '2026-11-21 09:50')->rules(['bufferTime' => 15]), [ConflictRule::CODE]];
		yield 'buffer before a booking' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->booked('2026-11-21 11:10', '2026-11-21 12:00')->rules(['bufferTime' => 15]), [ConflictRule::CODE]];
		yield 'buffer exactly respected' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->booked('2026-11-21 08:00', '2026-11-21 09:45')->booked('2026-11-21 11:15', '2026-11-21 12:00')->rules(['bufferTime' => 15]), []];
		yield 'other resource' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->booked('2026-11-21 10:00', '2026-11-21 11:00', RequestBuilder::RESOURCE_ID + 1), []];
		yield 'every conflicting occurrence is reported' => [RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->occurrence('2026-11-22 10:00', '2026-11-22 11:00')->occurrence('2026-11-23 10:00', '2026-11-23 11:00')->booked('2026-11-21 10:00', '2026-11-21 11:00')->booked('2026-11-23 10:00', '2026-11-23 11:00'), [ConflictRule::CODE, ConflictRule::CODE]];
	}

	/**
	 * @param list<string> $expectedCodes
	 */
	#[DataProvider('requestProvider')]
	public function testCheck(RequestBuilder $builder, array $expectedCodes): void {
		$violations = (new ConflictRule())->check($builder->build());

		self::assertSame($expectedCodes, array_map(static fn (RuleViolation $v): string => $v->code, $violations));
		foreach ($violations as $violation) {
			self::assertNotSame('', $violation->message);
		}
	}
}
