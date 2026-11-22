<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

use DateTimeImmutable;

/**
 * The calendar period a quota applies to, in the schedule's time zone.
 */
enum QuotaPeriod: int {
	use KeyedEnum;

	case Day = 1;
	case Week = 2;
	case Month = 3;
	case Year = 4;

	/**
	 * The period a local time belongs to, e.g. "2027-01-11" for the week starting that Monday.
	 *
	 * @param DateTimeImmutable $local time in the schedule's time zone
	 * @param IsoWeekday $weekStart first day of the week
	 */
	public function bucket(DateTimeImmutable $local, IsoWeekday $weekStart): string {
		return match ($this) {
			self::Day => $local->format('Y-m-d'),
			self::Week => $local->modify('-' . (((int)$local->format('N') - $weekStart->value + 7) % 7) . ' days')->format('Y-m-d'),
			self::Month => $local->format('Y-m'),
			self::Year => $local->format('Y'),
		};
	}
}
