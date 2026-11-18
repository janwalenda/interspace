<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\ReservationStatus;

/**
 * Occupancy of one resource by one reservation instance (read model for conflicts and calendars).
 */
final readonly class ResourceBooking {
	public function __construct(
		public int $resourceId,
		public int $reservationId,
		public int $seriesId,
		public int $startsAt,
		public int $endsAt,
		public ReservationStatus $status,
	) {
	}
}
