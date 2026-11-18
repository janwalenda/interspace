<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Recurrence;

use Closure;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Recurrence\InvalidRecurrenceException;
use OCA\Interspace\Domain\Recurrence\RecurrenceRule;
use OCA\Interspace\Domain\Recurrence\RecurrenceType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecurrenceRule::class)]
#[CoversClass(InvalidRecurrenceException::class)]
final class RecurrenceRuleTest extends TestCase {
	/**
	 * @return iterable<string, array{Closure(): RecurrenceRule}>
	 */
	public static function invalidRuleProvider(): iterable {
		yield 'interval zero' => [static fn (): RecurrenceRule => RecurrenceRule::daily(0, count: 2)];
		yield 'interval too large' => [static fn (): RecurrenceRule => RecurrenceRule::daily(RecurrenceRule::MAX_INTERVAL + 1, count: 2)];
		yield 'no end' => [static fn (): RecurrenceRule => RecurrenceRule::daily(1)];
		yield 'both ends' => [static fn (): RecurrenceRule => RecurrenceRule::daily(1, until: '2026-12-01', count: 2)];
		yield 'count zero' => [static fn (): RecurrenceRule => RecurrenceRule::yearly(1, count: 0)];
		yield 'count too large' => [static fn (): RecurrenceRule => RecurrenceRule::monthlyByDay(1, count: RecurrenceRule::MAX_OCCURRENCES + 1)];
		yield 'impossible until date' => [static fn (): RecurrenceRule => RecurrenceRule::monthlyByWeekday(1, until: '2026-02-30')];
		yield 'until in wrong format' => [static fn (): RecurrenceRule => RecurrenceRule::daily(1, until: '01.12.2026')];
		yield 'weekly without weekdays' => [static fn (): RecurrenceRule => RecurrenceRule::weekly(1, [], count: 2)];
		yield 'custom without dates' => [static fn (): RecurrenceRule => RecurrenceRule::custom([])];
		yield 'custom with an invalid date' => [static fn (): RecurrenceRule => RecurrenceRule::custom(['2026-13-01'])];
		yield 'custom with too many dates' => [static fn (): RecurrenceRule => RecurrenceRule::custom(array_map(
			static fn (int $day): string => date('Y-m-d', 1_767_225_600 + $day * 86_400),
			range(1, RecurrenceRule::MAX_OCCURRENCES),
		))];
	}

	/**
	 * @param Closure(): RecurrenceRule $create
	 */
	#[DataProvider('invalidRuleProvider')]
	public function testInvalidRulesAreRejected(Closure $create): void {
		$this->expectException(InvalidRecurrenceException::class);
		$create();
	}

	public function testWeekdaysAreSortedAndUnique(): void {
		$rule = RecurrenceRule::weekly(1, [IsoWeekday::Friday, IsoWeekday::Monday, IsoWeekday::Friday], count: 3);

		self::assertSame([IsoWeekday::Monday, IsoWeekday::Friday], $rule->weekdays);
	}

	/**
	 * @return iterable<string, array{RecurrenceRule, array<string, mixed>}>
	 */
	public static function serializationProvider(): iterable {
		yield 'daily' => [RecurrenceRule::daily(2, count: 5), ['type' => 'daily', 'interval' => 2, 'count' => 5]];
		yield 'weekly' => [RecurrenceRule::weekly(1, [IsoWeekday::Tuesday, IsoWeekday::Thursday], until: '2027-03-01'), ['type' => 'weekly', 'interval' => 1, 'weekdays' => [2, 4], 'until' => '2027-03-01']];
		yield 'monthly by day' => [RecurrenceRule::monthlyByDay(1, count: 12), ['type' => 'monthly_by_day', 'interval' => 1, 'count' => 12]];
		yield 'monthly by weekday' => [RecurrenceRule::monthlyByWeekday(2, until: '2027-12-31'), ['type' => 'monthly_by_weekday', 'interval' => 2, 'until' => '2027-12-31']];
		yield 'yearly' => [RecurrenceRule::yearly(1, count: 3), ['type' => 'yearly', 'interval' => 1, 'count' => 3]];
		yield 'custom' => [RecurrenceRule::custom(['2027-01-02', '2027-01-01']), ['type' => 'custom', 'interval' => 1, 'dates' => ['2027-01-01', '2027-01-02']]];
	}

	/**
	 * @param array<string, mixed> $expected
	 */
	#[DataProvider('serializationProvider')]
	public function testRoundTripThroughArray(RecurrenceRule $rule, array $expected): void {
		self::assertSame($expected, $rule->toArray());
		self::assertEquals($rule, RecurrenceRule::fromArray($rule->toArray()));
	}

	public function testEndingOnReplacesTheEndCondition(): void {
		$weekly = RecurrenceRule::weekly(2, [IsoWeekday::Monday], count: 10)->endingOn('2027-02-01');
		self::assertSame(['type' => 'weekly', 'interval' => 2, 'weekdays' => [1], 'until' => '2027-02-01'], $weekly->toArray());

		$custom = RecurrenceRule::custom(['2027-01-05', '2027-01-10', '2027-01-20'])->endingOn('2027-01-10');
		self::assertSame(['2027-01-05', '2027-01-10'], $custom->dates);

		$this->expectException(InvalidRecurrenceException::class);
		RecurrenceRule::daily(1, count: 2)->endingOn('2027-13-01');
	}

	public function testFromArrayDefaultsIntervalToOne(): void {
		$rule = RecurrenceRule::fromArray(['type' => 'daily', 'count' => 2]);

		self::assertSame(RecurrenceType::Daily, $rule->type);
		self::assertSame(1, $rule->interval);
	}

	/**
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function malformedArrayProvider(): iterable {
		yield 'missing type' => [['interval' => 1, 'count' => 2]];
		yield 'unknown type' => [['type' => 'hourly', 'count' => 2]];
		yield 'type not a string' => [['type' => 1, 'count' => 2]];
		yield 'interval as string' => [['type' => 'daily', 'interval' => '2', 'count' => 2]];
		yield 'until as number' => [['type' => 'daily', 'until' => 20261201]];
		yield 'weekdays missing' => [['type' => 'weekly', 'count' => 2]];
		yield 'weekday out of range' => [['type' => 'weekly', 'weekdays' => [8], 'count' => 2]];
		yield 'weekday as string' => [['type' => 'weekly', 'weekdays' => ['1'], 'count' => 2]];
		yield 'dates not a list' => [['type' => 'custom', 'dates' => '2027-01-01']];
		yield 'date not a string' => [['type' => 'custom', 'dates' => [20270101]]];
	}

	/**
	 * @param array<string, mixed> $data
	 */
	#[DataProvider('malformedArrayProvider')]
	public function testMalformedArraysAreRejected(array $data): void {
		$this->expectException(InvalidRecurrenceException::class);
		RecurrenceRule::fromArray($data);
	}
}
