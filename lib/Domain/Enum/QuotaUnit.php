<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * What a quota limits.
 */
enum QuotaUnit: int {
	use KeyedEnum;

	/** Booked time in hours. */
	case Hours = 1;
	/** Number of reservations; every occurrence of a series counts. */
	case Reservations = 2;
}
