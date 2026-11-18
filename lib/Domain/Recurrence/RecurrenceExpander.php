<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Recurrence;

use DateTimeImmutable;
use Generator;
use OCA\Interspace\Domain\Enum\IsoWeekday;

/**
 * Expands a recurrence rule into concrete occurrences.
 *
 * Occurrences keep the wall-clock times of the first reservation in its time zone, so a
 * 10:00–11:00 booking stays 10:00–11:00 across daylight saving changes. Calendar dates that do
 * not exist for a rule (the 31st in short months, February 29 outside leap years, a fifth weekday
 * that a month does not have) are skipped, matching LibreBooking.
 */
final class RecurrenceExpander {
	private const DATE_FORMAT = 'Y-m-d';
	private const TIME_FORMAT = 'H:i:s';
	private const DAYS_PER_WEEK = 7;
	private const MONTHS_PER_YEAR = 12;
	/** Upper bound for candidate dates examined, protecting against rules that rarely match. */
	private const MAX_CANDIDATES = 20_000;

	/**
	 * @return non-empty-list<Occurrence> the first reservation followed by its repetitions, in chronological order
	 * @throws InvalidRecurrenceException if the rule would produce more than RecurrenceRule::MAX_OCCURRENCES occurrences
	 */
	public function expand(?RecurrenceRule $rule, DateTimeImmutable $start, DateTimeImmutable $end): array {
		if ($end <= $start) {
			throw new InvalidRecurrenceException('The end of a reservation must be after its start');
		}
		$first = new Occurrence($start, $end);
		if ($rule === null) {
			return [$first];
		}

		$firstDate = $start->format(self::DATE_FORMAT);
		$spanDays = (int)$this->midnight($start)->diff($this->midnight($end))->days;
		$startTime = $start->format(self::TIME_FORMAT);
		$endTime = $end->format(self::TIME_FORMAT);

		$occurrences = [$first];
		$examined = 0;
		foreach ($this->candidateDates($rule, $this->midnight($start)) as $date) {
			if (++$examined > self::MAX_CANDIDATES) {
				break;
			}
			$day = $date->format(self::DATE_FORMAT);
			if ($day <= $firstDate) {
				continue;
			}
			if ($rule->until !== null && $day > $rule->until) {
				break;
			}
			if ($rule->count !== null && count($occurrences) >= $rule->count) {
				break;
			}
			if (count($occurrences) >= RecurrenceRule::MAX_OCCURRENCES) {
				throw new InvalidRecurrenceException('A recurrence may not produce more than ' . RecurrenceRule::MAX_OCCURRENCES . ' occurrences');
			}
			$occurrences[] = new Occurrence(
				$this->at($date, $startTime),
				$this->at($date->modify("+{$spanDays} days"), $endTime),
			);
		}
		return $occurrences;
	}

	/**
	 * Candidate local dates (midnight, in the first reservation's time zone) in ascending order.
	 * Candidates on or before the first reservation's date are ignored by the caller; all
	 * generators except "custom" are infinite and terminated by the caller.
	 *
	 * @return Generator<int, DateTimeImmutable>
	 */
	private function candidateDates(RecurrenceRule $rule, DateTimeImmutable $first): Generator {
		return match ($rule->type) {
			RecurrenceType::Daily => $this->daily($first, $rule->interval),
			RecurrenceType::Weekly => $this->weekly($first, $rule->interval, $rule->weekdays),
			RecurrenceType::MonthlyByDay => $this->monthlyByDay($first, $rule->interval),
			RecurrenceType::MonthlyByWeekday => $this->monthlyByWeekday($first, $rule->interval),
			RecurrenceType::Yearly => $this->yearly($first, $rule->interval),
			RecurrenceType::Custom => $this->custom($first, $rule->dates),
		};
	}

	/**
	 * @return Generator<int, DateTimeImmutable>
	 */
	private function daily(DateTimeImmutable $first, int $interval): Generator {
		for ($step = 1; ; $step++) {
			yield $first->modify('+' . ($step * $interval) . ' days');
		}
	}

	/**
	 * Weeks are counted from the ISO week (Monday to Sunday) of the first reservation.
	 *
	 * @param list<IsoWeekday> $weekdays sorted ascending
	 * @return Generator<int, DateTimeImmutable>
	 */
	private function weekly(DateTimeImmutable $first, int $interval, array $weekdays): Generator {
		$monday = $first->modify('-' . (IsoWeekday::fromDate($first)->value - IsoWeekday::Monday->value) . ' days');
		for ($week = 0; ; $week += $interval) {
			foreach ($weekdays as $weekday) {
				yield $monday->modify('+' . ($week * self::DAYS_PER_WEEK + $weekday->value - IsoWeekday::Monday->value) . ' days');
			}
		}
	}

	/**
	 * @return Generator<int, DateTimeImmutable>
	 */
	private function monthlyByDay(DateTimeImmutable $first, int $interval): Generator {
		$day = (int)$first->format('j');
		for ($step = 1; ; $step++) {
			[$year, $month] = $this->addMonths($first, $step * $interval);
			if (checkdate($month, $day, $year)) {
				yield $first->setDate($year, $month, $day);
			}
		}
	}

	/**
	 * @return Generator<int, DateTimeImmutable>
	 */
	private function monthlyByWeekday(DateTimeImmutable $first, int $interval): Generator {
		$weekday = IsoWeekday::fromDate($first);
		$nth = intdiv((int)$first->format('j') - 1, self::DAYS_PER_WEEK) + 1;
		for ($step = 1; ; $step++) {
			[$year, $month] = $this->addMonths($first, $step * $interval);
			$date = $this->nthWeekdayOfMonth($first, $year, $month, $weekday, $nth);
			if ($date !== null) {
				yield $date;
			}
		}
	}

	/**
	 * @return Generator<int, DateTimeImmutable>
	 */
	private function yearly(DateTimeImmutable $first, int $interval): Generator {
		$month = (int)$first->format('n');
		$day = (int)$first->format('j');
		for ($step = 1; ; $step++) {
			$year = (int)$first->format('Y') + $step * $interval;
			if (checkdate($month, $day, $year)) {
				yield $first->setDate($year, $month, $day);
			}
		}
	}

	/**
	 * @param list<string> $dates sorted local dates (Y-m-d)
	 * @return Generator<int, DateTimeImmutable>
	 */
	private function custom(DateTimeImmutable $first, array $dates): Generator {
		foreach ($dates as $date) {
			[$year, $month, $day] = array_map('intval', explode('-', $date));
			yield $first->setDate($year, $month, $day);
		}
	}

	/**
	 * @return array{int, int} year and month (1-12)
	 */
	private function addMonths(DateTimeImmutable $date, int $months): array {
		$index = (int)$date->format('Y') * self::MONTHS_PER_YEAR + (int)$date->format('n') - 1 + $months;
		return [intdiv($index, self::MONTHS_PER_YEAR), $index % self::MONTHS_PER_YEAR + 1];
	}

	private function nthWeekdayOfMonth(DateTimeImmutable $reference, int $year, int $month, IsoWeekday $weekday, int $nth): ?DateTimeImmutable {
		$firstOfMonth = $reference->setDate($year, $month, 1);
		$offset = ($weekday->value - IsoWeekday::fromDate($firstOfMonth)->value + self::DAYS_PER_WEEK) % self::DAYS_PER_WEEK;
		$day = 1 + $offset + ($nth - 1) * self::DAYS_PER_WEEK;
		return checkdate($month, $day, $year) ? $firstOfMonth->setDate($year, $month, $day) : null;
	}

	private function midnight(DateTimeImmutable $date): DateTimeImmutable {
		return $date->setTime(0, 0);
	}

	private function at(DateTimeImmutable $date, string $time): DateTimeImmutable {
		[$hour, $minute, $second] = array_map('intval', explode(':', $time));
		return $date->setTime($hour, $minute, $second);
	}
}
