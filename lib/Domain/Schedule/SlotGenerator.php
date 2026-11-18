<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Schedule;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Interspace\Domain\Enum\IsoWeekday;

/**
 * Turns a slot layout into concrete slots for a range of calendar days.
 *
 * Slots are placed by wall-clock time in the schedule time zone. A slot that disappears in the
 * daylight saving gap (e.g. 02:00-03:00 when clocks jump to 03:00) is skipped.
 */
final class SlotGenerator {
	public const MAX_DAYS = 62;
	private const MINUTES_PER_HOUR = 60;

	/**
	 * @param string $firstDay local calendar date (Y-m-d) of the first day
	 * @return list<GeneratedSlot> ordered by start time
	 * @throws InvalidSlotLayoutException for an invalid date or day count
	 */
	public function generate(SlotLayout $layout, DateTimeZone $timeZone, string $firstDay, int $days): array {
		if ($days < 1 || $days > self::MAX_DAYS) {
			throw new InvalidSlotLayoutException('Slots can be generated for 1 to ' . self::MAX_DAYS . ' days');
		}
		$midnight = DateTimeImmutable::createFromFormat('!Y-m-d', $firstDay, $timeZone);
		if ($midnight === false || $midnight->format('Y-m-d') !== $firstDay) {
			throw new InvalidSlotLayoutException("Invalid date \"{$firstDay}\", expected Y-m-d");
		}

		$generated = [];
		for ($day = 0; $day < $days; $day++) {
			$date = $midnight->modify("+{$day} days");
			foreach ($layout->slotsFor(IsoWeekday::fromDate($date)) as $slot) {
				$start = $this->at($date, $slot->startMinute);
				$end = $this->at($date, $slot->endMinute);
				if ($end <= $start) {
					continue;
				}
				$generated[] = new GeneratedSlot($start, $end, $slot->bookable, $slot->label);
			}
		}
		return $generated;
	}

	private function at(DateTimeImmutable $midnight, int $minute): DateTimeImmutable {
		if ($minute === SlotDefinition::MINUTES_PER_DAY) {
			return $midnight->modify('+1 day');
		}
		return $midnight->setTime(intdiv($minute, self::MINUTES_PER_HOUR), $minute % self::MINUTES_PER_HOUR);
	}
}
