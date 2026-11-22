<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Reminder;

/**
 * Decides which reminders are due: a reminder is due from its time until the moment it announces,
 * so a late background job still sends it, but never after the reservation started or ended.
 */
final class ReminderPlanner {
	private const SECONDS_PER_MINUTE = 60;

	/**
	 * @param list<ReminderCandidate> $candidates
	 * @return list<DueReminder>
	 */
	public function due(array $candidates, int $now): array {
		$due = [];
		foreach ($candidates as $candidate) {
			foreach ([[ReminderKind::Start, $candidate->beforeStart, $candidate->start], [ReminderKind::End, $candidate->beforeEnd, $candidate->end]] as [$kind, $minutes, $moment]) {
				if ($minutes === null) {
					continue;
				}
				$dueAt = $moment - $minutes * self::SECONDS_PER_MINUTE;
				if ($dueAt <= $now && $now < $moment) {
					$due[] = new DueReminder($candidate->reservationId, $candidate->seriesId, $kind, $dueAt);
				}
			}
		}
		return $due;
	}
}
