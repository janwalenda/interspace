<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * What an iCalendar subscription token exposes.
 */
enum CalendarTokenScope: int {
	use KeyedEnum;

	/** The owner's own reservations. */
	case User = 1;
	/** All reservations of one resource. */
	case Resource = 2;
}
