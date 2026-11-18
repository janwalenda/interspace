<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * Lifecycle status of a reservation series. The integer values are persisted and must never change.
 */
enum ReservationStatus: int {
	use KeyedEnum;

	/** Confirmed; blocks the booked time. */
	case Approved = 1;
	/** Waiting for approval by a resource administrator; blocks the booked time. */
	case Pending = 2;
	/** Declined by a resource administrator. */
	case Rejected = 3;
	/** Withdrawn by the owner or an administrator. */
	case Cancelled = 4;

	/**
	 * Statuses whose reservations occupy the booked time and therefore cause conflicts.
	 *
	 * @param bool $pendingBlocks whether reservations waiting for approval block the time as well
	 * @return list<self>
	 */
	public static function blocking(bool $pendingBlocks = true): array {
		return $pendingBlocks ? [self::Approved, self::Pending] : [self::Approved];
	}

	/**
	 * Statuses shown in schedules: confirmed reservations and those waiting for approval.
	 *
	 * @return list<self>
	 */
	public static function visible(): array {
		return [self::Approved, self::Pending];
	}

	/**
	 * Only reservations waiting for approval can be approved or rejected.
	 */
	public function canTransitionTo(self $target): bool {
		return $this === self::Pending && ($target === self::Approved || $target === self::Rejected);
	}

	public function isBlocking(): bool {
		return in_array($this, self::blocking(), true);
	}
}
