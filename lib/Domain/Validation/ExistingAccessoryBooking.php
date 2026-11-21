<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation;

/**
 * An accessory used by another reservation (UTC Unix timestamps, end exclusive).
 */
final readonly class ExistingAccessoryBooking {
	public function __construct(
		public int $accessoryId,
		public int $start,
		public int $end,
		public int $quantity,
	) {
	}
}
