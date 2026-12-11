<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Reminder;

/**
 * Whether a reminder announces the start or the end of a reservation.
 */
enum ReminderKind: int {
	case Start = 1;
	case End = 2;
}
