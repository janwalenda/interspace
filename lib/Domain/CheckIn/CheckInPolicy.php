<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\CheckIn;

/**
 * When people may check in and out, and when a reservation nobody checked in to is released
 * (UTC Unix timestamps).
 */
final class CheckInPolicy {
	/** Check-in opens this long before the start. */
	public const OPENS_BEFORE = 15 * 60;
	private const SECONDS_PER_MINUTE = 60;

	public function canCheckIn(int $now, int $start, int $end, ?int $checkedInAt): bool {
		return $checkedInAt === null && $now >= $start - self::OPENS_BEFORE && $now < $end;
	}

	public function canCheckOut(int $now, int $end, ?int $checkedInAt, ?int $checkedOutAt): bool {
		return $checkedInAt !== null && $checkedOutAt === null && $now < $end;
	}

	/**
	 * When an occurrence without check-in is released; null if it is never released.
	 *
	 * @param int|null $autoReleaseAfter minutes after the start
	 */
	public function releaseAt(int $start, ?int $autoReleaseAfter): ?int {
		return $autoReleaseAfter === null ? null : $start + $autoReleaseAfter * self::SECONDS_PER_MINUTE;
	}

	/**
	 * @param int|null $autoReleaseAfter minutes after the start
	 */
	public function isReleaseDue(int $now, int $start, int $end, ?int $autoReleaseAfter, ?int $checkedInAt): bool {
		$releaseAt = $this->releaseAt($start, $autoReleaseAfter);
		return $checkedInAt === null && $releaseAt !== null && $now >= $releaseAt && $now < $end;
	}
}
