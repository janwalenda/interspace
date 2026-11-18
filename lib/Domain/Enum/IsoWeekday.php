<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

use DateTimeInterface;

/**
 * Weekday numbering according to ISO-8601 (`DateTimeInterface::format('N')`).
 */
enum IsoWeekday: int {
	case Monday = 1;
	case Tuesday = 2;
	case Wednesday = 3;
	case Thursday = 4;
	case Friday = 5;
	case Saturday = 6;
	case Sunday = 7;

	public static function fromDate(DateTimeInterface $date): self {
		return self::from((int)$date->format('N'));
	}
}
