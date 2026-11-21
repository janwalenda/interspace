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
use OCA\Interspace\Domain\Validation\AccessoryBinding;
use OCA\Interspace\Domain\Validation\ExistingAccessoryBooking;
use OCA\Interspace\Domain\Validation\RequestedAccessory;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ResourceConstraints;
use OCA\Interspace\Domain\Validation\Rule\AccessoryAvailabilityRule;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCA\Interspace\Tests\Unit\Domain\Validation\RequestBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessoryAvailabilityRule::class)]
#[CoversClass(RequestedAccessory::class)]
#[CoversClass(ExistingAccessoryBooking::class)]
#[UsesClass(AccessoryBinding::class)]
#[UsesClass(ReservationRequest::class)]
#[UsesClass(ResourceConstraints::class)]
#[UsesClass(RuleViolation::class)]
#[UsesClass(Occurrence::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(ResourceStatus::class)]
final class AccessoryAvailabilityRuleTest extends TestCase {
	/**
	 * @return iterable<string, array{RequestBuilder, list<int>}> expected quantities left per violation
	 */
	public static function requestProvider(): iterable {
		$hour = static fn (): RequestBuilder => RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00');
		yield 'unlimited' => [$hour()->accessory(50)->accessoryBooked('2026-11-21 10:00', '2026-11-21 11:00', 100), []];
		yield 'not requested' => [$hour()->accessory(0, 1)->accessoryBooked('2026-11-21 10:00', '2026-11-21 11:00', 1), []];
		yield 'enough in stock' => [$hour()->accessory(2, 3)->accessoryBooked('2026-11-21 10:00', '2026-11-21 11:00', 1), []];
		yield 'exactly the rest' => [$hour()->accessory(2, 3)->accessoryBooked('2026-11-21 09:30', '2026-11-21 10:30', 1), []];
		yield 'too few left' => [$hour()->accessory(2, 3)->accessoryBooked('2026-11-21 10:30', '2026-11-21 12:00', 2), [1]];
		yield 'more than the stock' => [$hour()->accessory(4, 3), [3]];
		yield 'none at all' => [$hour()->accessory(1, 0), [0]];
		yield 'touching bookings do not count' => [
			$hour()->accessory(1, 1)->accessoryBooked('2026-11-21 09:00', '2026-11-21 10:00', 1)->accessoryBooked('2026-11-21 11:00', '2026-11-21 12:00', 1),
			[],
		];
		yield 'bookings one after the other count once' => [
			$hour()->accessory(1, 2)->accessoryBooked('2026-11-21 10:00', '2026-11-21 10:30', 1)->accessoryBooked('2026-11-21 10:30', '2026-11-21 11:00', 1),
			[],
		];
		yield 'overlapping bookings add up' => [
			$hour()->accessory(1, 2)->accessoryBooked('2026-11-21 10:00', '2026-11-21 10:45', 1)->accessoryBooked('2026-11-21 10:30', '2026-11-21 11:00', 1),
			[0],
		];
		yield 'more booked than in stock' => [$hour()->accessory(1, 2)->accessoryBooked('2026-11-21 10:00', '2026-11-21 11:00', 3), [0]];
		yield 'other accessory' => [$hour()->accessory(1, 1)->accessoryBooked('2026-11-21 10:00', '2026-11-21 11:00', 1, RequestBuilder::ACCESSORY_ID + 1), []];
		yield 'only the busy occurrence' => [
			$hour()->occurrence('2026-11-22 10:00', '2026-11-22 11:00')->occurrence('2026-11-23 10:00', '2026-11-23 11:00')
				->accessory(1, 1)->accessoryBooked('2026-11-22 10:15', '2026-11-22 10:30', 1),
			[0],
		];
	}

	/**
	 * @param list<int> $left
	 */
	#[DataProvider('requestProvider')]
	public function testCheck(RequestBuilder $builder, array $left): void {
		$violations = (new AccessoryAvailabilityRule())->check($builder->build());

		self::assertSame($left, array_map(static fn (RuleViolation $v): int|string|null => $v->parameters['quantity'] ?? null, $violations));
		foreach ($violations as $violation) {
			self::assertSame(AccessoryAvailabilityRule::CODE, $violation->code);
			self::assertSame('Projector', $violation->parameters['accessory'] ?? null);
		}
	}

	public function testViolationNamesTheOccurrence(): void {
		$violations = (new AccessoryAvailabilityRule())->check(RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')
			->occurrence('2026-11-22 10:00', '2026-11-22 11:00')
			->accessory(1, 1)
			->accessoryBooked('2026-11-22 10:00', '2026-11-22 11:00', 1)
			->build());

		self::assertCount(1, $violations);
		self::assertEquals(RequestBuilder::time('2026-11-22 10:00'), $violations[0]->occurrenceStart);
		self::assertSame('Only 0 × Projector available', $violations[0]->message);
	}

	public function testStockSmallerThanRequestIsReportedOnceForTheSeries(): void {
		$violations = (new AccessoryAvailabilityRule())->check(RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')
			->occurrence('2026-11-22 10:00', '2026-11-22 11:00')
			->accessory(5, 2)
			->build());

		self::assertCount(1, $violations);
		self::assertNull($violations[0]->occurrenceStart);
	}
}
