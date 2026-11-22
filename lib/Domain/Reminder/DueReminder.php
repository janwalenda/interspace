<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Reminder;

/**
 * A reminder to send now.
 */
final readonly class DueReminder {
	/**
	 * @param int $dueAt when the reminder was due; part of its identity, so a moved reservation is reminded again
	 */
	public function __construct(
		public int $reservationId,
		public int $seriesId,
		public ReminderKind $kind,
		public int $dueAt,
	) {
	}
}
