<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Reminder;

/**
 * A reservation occurrence whose series asks for reminders (UTC Unix timestamps).
 */
final readonly class ReminderCandidate {
	/**
	 * @param int|null $beforeStart minutes before the start to remind
	 * @param int|null $beforeEnd minutes before the end to remind
	 */
	public function __construct(
		public int $reservationId,
		public int $seriesId,
		public int $start,
		public int $end,
		public ?int $beforeStart,
		public ?int $beforeEnd,
	) {
	}
}
