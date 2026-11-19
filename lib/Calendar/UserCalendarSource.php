<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar;

use OCP\IUser;

/**
 * Reservations a user owns or takes part in, with all details.
 */
final readonly class UserCalendarSource implements CalendarSource {
	public function __construct(
		private CalendarData $data,
		private IUser $user,
	) {
	}

	#[\Override]
	public function snapshots(int $from, int $to): array {
		return $this->data->forUser($this->user, $from, $to);
	}
}
