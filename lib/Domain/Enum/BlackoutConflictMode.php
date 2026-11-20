<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * What happens to existing reservations when a blackout covers their time.
 */
enum BlackoutConflictMode: int {
	use KeyedEnum;

	/** Reservations stay; only new bookings are prevented. */
	case Keep = 1;
	/** Affected occurrences are cancelled and everybody involved is notified. */
	case Cancel = 2;
}
