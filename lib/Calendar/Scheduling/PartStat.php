<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar\Scheduling;

use OCA\Interspace\Domain\Enum\ReservationStatus;

/**
 * A room's answer to an invitation (iCalendar PARTSTAT).
 */
enum PartStat: string {
	case Accepted = 'ACCEPTED';
	case Tentative = 'TENTATIVE';
	case Declined = 'DECLINED';

	/**
	 * Approved reservations accept, pending ones wait for approval, rejected and cancelled ones decline.
	 */
	public static function of(ReservationStatus $status): self {
		return match ($status) {
			ReservationStatus::Approved => self::Accepted,
			ReservationStatus::Pending => self::Tentative,
			ReservationStatus::Rejected, ReservationStatus::Cancelled => self::Declined,
		};
	}
}
