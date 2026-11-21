<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

/**
 * Use of an accessory by one reservation occurrence (read model for availability checks).
 */
final readonly class AccessoryBooking {
	public function __construct(
		public int $accessoryId,
		public int $reservationId,
		public int $startsAt,
		public int $endsAt,
		public int $quantity,
	) {
	}
}
