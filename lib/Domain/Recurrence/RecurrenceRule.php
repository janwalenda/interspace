<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Recurrence;

use DateTimeImmutable;
use OCA\Interspace\Domain\Enum\IsoWeekday;

/**
 * Validated description of how a reservation repeats.
 *
 * Every rule except "custom" needs an end: either an inclusive local end date (`until`) or a
 * number of occurrences (`count`, including the first reservation). Dates are local calendar
 * dates (`Y-m-d`) in the schedule time zone.
 */
final readonly class RecurrenceRule {
	public const MAX_OCCURRENCES = 500;
	public const MAX_INTERVAL = 99;
	private const DATE_FORMAT = 'Y-m-d';

	/**
	 * @param positive-int $interval
	 * @param list<IsoWeekday> $weekdays sorted, unique; only for weekly rules
	 * @param string|null $until inclusive local end date (Y-m-d)
	 * @param positive-int|null $count number of occurrences including the first one
	 * @param list<string> $dates sorted, unique local dates (Y-m-d); only for custom rules
	 */
	private function __construct(
		public RecurrenceType $type,
		public int $interval,
		public array $weekdays,
		public ?string $until,
		public ?int $count,
		public array $dates,
	) {
	}

	public static function daily(int $interval, ?string $until = null, ?int $count = null): self {
		return self::withEnd(RecurrenceType::Daily, $interval, [], $until, $count);
	}

	/**
	 * @param list<IsoWeekday> $weekdays
	 */
	public static function weekly(int $interval, array $weekdays, ?string $until = null, ?int $count = null): self {
		if ($weekdays === []) {
			throw new InvalidRecurrenceException('A weekly recurrence needs at least one weekday');
		}
		$unique = array_values(array_unique(array_map(static fn (IsoWeekday $day): int => $day->value, $weekdays)));
		sort($unique);
		$sorted = array_map(static fn (int $day): IsoWeekday => IsoWeekday::from($day), $unique);
		return self::withEnd(RecurrenceType::Weekly, $interval, $sorted, $until, $count);
	}

	public static function monthlyByDay(int $interval, ?string $until = null, ?int $count = null): self {
		return self::withEnd(RecurrenceType::MonthlyByDay, $interval, [], $until, $count);
	}

	public static function monthlyByWeekday(int $interval, ?string $until = null, ?int $count = null): self {
		return self::withEnd(RecurrenceType::MonthlyByWeekday, $interval, [], $until, $count);
	}

	public static function yearly(int $interval, ?string $until = null, ?int $count = null): self {
		return self::withEnd(RecurrenceType::Yearly, $interval, [], $until, $count);
	}

	/**
	 * @param list<string> $dates additional local dates (Y-m-d) besides the first reservation
	 */
	public static function custom(array $dates): self {
		if ($dates === []) {
			throw new InvalidRecurrenceException('A custom recurrence needs at least one date');
		}
		$valid = array_values(array_unique(array_map(self::validDate(...), $dates)));
		sort($valid);
		if (count($valid) + 1 > self::MAX_OCCURRENCES) {
			throw new InvalidRecurrenceException('A recurrence may not produce more than ' . self::MAX_OCCURRENCES . ' occurrences');
		}
		return new self(RecurrenceType::Custom, 1, [], null, null, $valid);
	}

	/**
	 * The same rule ending on the given local date (inclusive), used when a series is split.
	 * Custom rules keep only their dates up to that day.
	 *
	 * @throws InvalidRecurrenceException for an invalid date
	 */
	public function endingOn(string $lastDate): self {
		$lastDate = self::validDate($lastDate);
		if ($this->type === RecurrenceType::Custom) {
			$dates = array_values(array_filter($this->dates, static fn (string $date): bool => $date <= $lastDate));
			return new self(RecurrenceType::Custom, 1, [], null, null, $dates);
		}
		return new self($this->type, $this->interval, $this->weekdays, $lastDate, null, []);
	}

	/**
	 * Restore a rule from its persisted array form.
	 *
	 * @param array<array-key, mixed> $data
	 * @throws InvalidRecurrenceException
	 */
	public static function fromArray(array $data): self {
		$typeValue = self::optionalString($data, 'type');
		$type = $typeValue === null ? null : RecurrenceType::tryFrom($typeValue);
		if ($type === null) {
			throw new InvalidRecurrenceException('Unknown recurrence type');
		}
		$interval = self::optionalInt($data, 'interval') ?? 1;
		$until = self::optionalString($data, 'until');
		$count = self::optionalInt($data, 'count');

		return match ($type) {
			RecurrenceType::Daily => self::daily($interval, $until, $count),
			RecurrenceType::Weekly => self::weekly($interval, self::weekdayList($data['weekdays'] ?? null), $until, $count),
			RecurrenceType::MonthlyByDay => self::monthlyByDay($interval, $until, $count),
			RecurrenceType::MonthlyByWeekday => self::monthlyByWeekday($interval, $until, $count),
			RecurrenceType::Yearly => self::yearly($interval, $until, $count),
			RecurrenceType::Custom => self::custom(self::stringList($data['dates'] ?? null)),
		};
	}

	/**
	 * @return array{type: string, interval: int, weekdays?: list<int>, until?: string, count?: int, dates?: list<string>}
	 */
	public function toArray(): array {
		$data = ['type' => $this->type->value, 'interval' => $this->interval];
		if ($this->weekdays !== []) {
			$data['weekdays'] = array_map(static fn (IsoWeekday $day): int => $day->value, $this->weekdays);
		}
		if ($this->until !== null) {
			$data['until'] = $this->until;
		}
		if ($this->count !== null) {
			$data['count'] = $this->count;
		}
		if ($this->dates !== []) {
			$data['dates'] = $this->dates;
		}
		return $data;
	}

	/**
	 * @return positive-int
	 */
	private static function validInterval(int $interval): int {
		if ($interval < 1 || $interval > self::MAX_INTERVAL) {
			throw new InvalidRecurrenceException('The interval must be between 1 and ' . self::MAX_INTERVAL);
		}
		return $interval;
	}

	/**
	 * Validate interval and end condition of a rule that is not "custom".
	 *
	 * @param list<IsoWeekday> $weekdays
	 */
	private static function withEnd(RecurrenceType $type, int $interval, array $weekdays, ?string $until, ?int $count): self {
		if (($until === null) === ($count === null)) {
			throw new InvalidRecurrenceException('A recurrence needs exactly one of "until" or "count"');
		}
		if ($count !== null && ($count < 1 || $count > self::MAX_OCCURRENCES)) {
			throw new InvalidRecurrenceException('The number of occurrences must be between 1 and ' . self::MAX_OCCURRENCES);
		}
		/** @var positive-int|null $count */
		return new self($type, self::validInterval($interval), $weekdays, $until === null ? null : self::validDate($until), $count, []);
	}

	private static function validDate(string $date): string {
		$parsed = DateTimeImmutable::createFromFormat('!' . self::DATE_FORMAT, $date);
		if ($parsed === false || $parsed->format(self::DATE_FORMAT) !== $date) {
			throw new InvalidRecurrenceException("Invalid date \"{$date}\", expected Y-m-d");
		}
		return $date;
	}

	/**
	 * @param array<array-key, mixed> $data
	 */
	private static function optionalInt(array $data, string $key): ?int {
		if (!array_key_exists($key, $data) || $data[$key] === null) {
			return null;
		}
		if (!is_int($data[$key])) {
			throw new InvalidRecurrenceException("\"{$key}\" must be an integer");
		}
		return $data[$key];
	}

	/**
	 * @param array<array-key, mixed> $data
	 */
	private static function optionalString(array $data, string $key): ?string {
		if (!array_key_exists($key, $data) || $data[$key] === null) {
			return null;
		}
		if (!is_string($data[$key])) {
			throw new InvalidRecurrenceException("\"{$key}\" must be a string");
		}
		return $data[$key];
	}

	/**
	 * @return list<IsoWeekday>
	 */
	private static function weekdayList(mixed $value): array {
		if (!is_array($value)) {
			throw new InvalidRecurrenceException('"weekdays" must be a list of ISO weekday numbers');
		}
		return array_values(array_map(static function (mixed $day): IsoWeekday {
			$weekday = is_int($day) ? IsoWeekday::tryFrom($day) : null;
			if ($weekday === null) {
				throw new InvalidRecurrenceException('"weekdays" must be a list of ISO weekday numbers');
			}
			return $weekday;
		}, $value));
	}

	/**
	 * @return list<string>
	 */
	private static function stringList(mixed $value): array {
		if (!is_array($value)) {
			throw new InvalidRecurrenceException('"dates" must be a list of dates');
		}
		return array_values(array_map(static function (mixed $item): string {
			if (!is_string($item)) {
				throw new InvalidRecurrenceException('"dates" must be a list of dates');
			}
			return $item;
		}, $value));
	}
}
