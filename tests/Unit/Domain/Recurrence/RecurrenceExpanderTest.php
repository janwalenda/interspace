<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Recurrence;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Recurrence\InvalidRecurrenceException;
use OCA\Interspace\Domain\Recurrence\Occurrence;
use OCA\Interspace\Domain\Recurrence\RecurrenceExpander;
use OCA\Interspace\Domain\Recurrence\RecurrenceRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecurrenceExpander::class)]
#[CoversClass(Occurrence::class)]
#[UsesClass(RecurrenceRule::class)]
#[UsesClass(IsoWeekday::class)]
final class RecurrenceExpanderTest extends TestCase {
	private const TZ = 'Europe/Berlin';

	/**
	 * @return iterable<string, array{RecurrenceRule|null, string, string, list<string>}>
	 */
	public static function ruleProvider(): iterable {
		yield 'no recurrence' => [null, '2026-11-16 10:00', '2026-11-16 11:00', ['2026-11-16 10:00 → 2026-11-16 11:00']];

		yield 'daily, count includes the first reservation' => [
			RecurrenceRule::daily(1, count: 3), '2026-11-16 10:00', '2026-11-16 11:00',
			['2026-11-16 10:00 → 2026-11-16 11:00', '2026-11-17 10:00 → 2026-11-17 11:00', '2026-11-18 10:00 → 2026-11-18 11:00'],
		];
		yield 'every other day until an inclusive date' => [
			RecurrenceRule::daily(2, until: '2026-11-20'), '2026-11-16 10:00', '2026-11-16 11:00',
			['2026-11-16 10:00 → 2026-11-16 11:00', '2026-11-18 10:00 → 2026-11-18 11:00', '2026-11-20 10:00 → 2026-11-20 11:00'],
		];
		yield 'until before the second occurrence' => [
			RecurrenceRule::daily(7, until: '2026-11-20'), '2026-11-16 10:00', '2026-11-16 11:00',
			['2026-11-16 10:00 → 2026-11-16 11:00'],
		];

		yield 'weekly on Monday and Wednesday' => [
			RecurrenceRule::weekly(1, [IsoWeekday::Wednesday, IsoWeekday::Monday], count: 4), '2026-11-16 09:00', '2026-11-16 09:30',
			['2026-11-16 09:00 → 2026-11-16 09:30', '2026-11-18 09:00 → 2026-11-18 09:30', '2026-11-23 09:00 → 2026-11-23 09:30', '2026-11-25 09:00 → 2026-11-25 09:30'],
		];
		yield 'every second week, first reservation on a day outside the rule' => [
			RecurrenceRule::weekly(2, [IsoWeekday::Monday, IsoWeekday::Friday], count: 4), '2026-11-18 09:00', '2026-11-18 10:00',
			['2026-11-18 09:00 → 2026-11-18 10:00', '2026-11-20 09:00 → 2026-11-20 10:00', '2026-11-30 09:00 → 2026-11-30 10:00', '2026-12-04 09:00 → 2026-12-04 10:00'],
		];
		yield 'weekly across the year boundary' => [
			RecurrenceRule::weekly(1, [IsoWeekday::Thursday], count: 3), '2026-12-24 12:00', '2026-12-24 13:00',
			['2026-12-24 12:00 → 2026-12-24 13:00', '2026-12-31 12:00 → 2026-12-31 13:00', '2027-01-07 12:00 → 2027-01-07 13:00'],
		];

		yield 'monthly on the 31st skips short months' => [
			RecurrenceRule::monthlyByDay(1, count: 4), '2027-01-31 08:00', '2027-01-31 09:00',
			['2027-01-31 08:00 → 2027-01-31 09:00', '2027-03-31 08:00 → 2027-03-31 09:00', '2027-05-31 08:00 → 2027-05-31 09:00', '2027-07-31 08:00 → 2027-07-31 09:00'],
		];
		yield 'quarterly on the 15th' => [
			RecurrenceRule::monthlyByDay(3, until: '2027-06-30'), '2026-12-15 08:00', '2026-12-15 09:00',
			['2026-12-15 08:00 → 2026-12-15 09:00', '2027-03-15 08:00 → 2027-03-15 09:00', '2027-06-15 08:00 → 2027-06-15 09:00'],
		];

		yield 'monthly on the second Tuesday' => [
			RecurrenceRule::monthlyByWeekday(1, count: 3), '2026-11-10 14:00', '2026-11-10 15:00',
			['2026-11-10 14:00 → 2026-11-10 15:00', '2026-12-08 14:00 → 2026-12-08 15:00', '2027-01-12 14:00 → 2027-01-12 15:00'],
		];
		yield 'monthly on the fifth Thursday skips months without one' => [
			RecurrenceRule::monthlyByWeekday(1, count: 3), '2026-10-29 14:00', '2026-10-29 15:00',
			['2026-10-29 14:00 → 2026-10-29 15:00', '2026-12-31 14:00 → 2026-12-31 15:00', '2027-04-29 14:00 → 2027-04-29 15:00'],
		];

		yield 'yearly on February 29 only in leap years' => [
			RecurrenceRule::yearly(1, count: 2), '2028-02-29 10:00', '2028-02-29 12:00',
			['2028-02-29 10:00 → 2028-02-29 12:00', '2032-02-29 10:00 → 2032-02-29 12:00'],
		];

		yield 'custom dates are sorted, deduplicated and must follow the first reservation' => [
			RecurrenceRule::custom(['2026-12-01', '2026-11-01', '2026-11-20', '2026-12-01']), '2026-11-16 10:00', '2026-11-16 11:00',
			['2026-11-16 10:00 → 2026-11-16 11:00', '2026-11-20 10:00 → 2026-11-20 11:00', '2026-12-01 10:00 → 2026-12-01 11:00'],
		];

		yield 'multi-day reservations keep their span' => [
			RecurrenceRule::weekly(1, [IsoWeekday::Friday], count: 2), '2026-11-20 18:00', '2026-11-23 09:00',
			['2026-11-20 18:00 → 2026-11-23 09:00', '2026-11-27 18:00 → 2026-11-30 09:00'],
		];
	}

	/**
	 * @param list<string> $expected
	 */
	#[DataProvider('ruleProvider')]
	public function testExpand(?RecurrenceRule $rule, string $start, string $end, array $expected): void {
		$occurrences = (new RecurrenceExpander())->expand($rule, $this->local($start), $this->local($end));

		self::assertSame($expected, array_map($this->format(...), $occurrences));
	}

	public function testWallClockTimeIsKeptAcrossDaylightSavingTime(): void {
		// Berlin switches from CEST (UTC+2) to CET (UTC+1) on 2026-10-25.
		$occurrences = (new RecurrenceExpander())->expand(RecurrenceRule::daily(1, count: 2), $this->local('2026-10-24 10:00'), $this->local('2026-10-24 11:00'));

		self::assertSame(['2026-10-24 10:00 → 2026-10-24 11:00', '2026-10-25 10:00 → 2026-10-25 11:00'], array_map($this->format(...), $occurrences));
		self::assertSame(25 * 3600, $occurrences[1]->start->getTimestamp() - $occurrences[0]->start->getTimestamp());
		self::assertSame(3600, $occurrences[1]->end->getTimestamp() - $occurrences[1]->start->getTimestamp());
	}

	public function testMaximumNumberOfOccurrencesIsAllowed(): void {
		$occurrences = (new RecurrenceExpander())->expand(RecurrenceRule::daily(1, count: RecurrenceRule::MAX_OCCURRENCES), $this->local('2026-01-01 10:00'), $this->local('2026-01-01 11:00'));

		self::assertCount(RecurrenceRule::MAX_OCCURRENCES, $occurrences);
	}

	public function testUntilProducingTooManyOccurrencesIsRejected(): void {
		$this->expectException(InvalidRecurrenceException::class);

		(new RecurrenceExpander())->expand(RecurrenceRule::daily(1, until: '2030-01-01'), $this->local('2026-01-01 10:00'), $this->local('2026-01-01 11:00'));
	}

	public function testEndMustFollowStart(): void {
		$this->expectException(InvalidRecurrenceException::class);

		(new RecurrenceExpander())->expand(null, $this->local('2026-01-01 10:00'), $this->local('2026-01-01 10:00'));
	}

	private function local(string $dateTime): DateTimeImmutable {
		return new DateTimeImmutable($dateTime, new DateTimeZone(self::TZ));
	}

	private function format(Occurrence $occurrence): string {
		return $occurrence->start->format('Y-m-d H:i') . ' → ' . $occurrence->end->format('Y-m-d H:i');
	}
}
