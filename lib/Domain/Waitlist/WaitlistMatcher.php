<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Waitlist;

use OCA\Interspace\Domain\Validation\ExistingBlackout;
use OCA\Interspace\Domain\Validation\ExistingBooking;

/**
 * Decides whether a time somebody waits for can be booked again (UTC Unix timestamps).
 *
 * The time is free when the resource is bookable, no blocking booking overlaps it including the
 * resource's buffer time, and no blackout overlaps it. These are the same checks as for a booking.
 */
final class WaitlistMatcher {
	private const SECONDS_PER_MINUTE = 60;

	/**
	 * @param int $bufferMinutes buffer time of the resource
	 * @param list<ExistingBooking> $bookings blocking bookings around the time, of any resource
	 * @param list<ExistingBlackout> $blackouts blackouts around the time, of any resource
	 */
	public function isFree(int $resourceId, int $start, int $end, bool $bookable, int $bufferMinutes, array $bookings, array $blackouts): bool {
		if (!$bookable) {
			return false;
		}
		$buffer = $bufferMinutes * self::SECONDS_PER_MINUTE;
		foreach ($bookings as $booking) {
			if ($booking->resourceId === $resourceId && $booking->start < $end + $buffer && $booking->end > $start - $buffer) {
				return false;
			}
		}
		foreach ($blackouts as $blackout) {
			if ($blackout->resourceId === $resourceId && $blackout->start < $end && $blackout->end > $start) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A request is over once its time has started; nobody is told about it anymore.
	 */
	public function isOver(int $now, int $start): bool {
		return $now >= $start;
	}
}
