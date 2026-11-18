<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation;

/**
 * A reservation that already occupies a resource (UTC Unix timestamps, end exclusive).
 */
final readonly class ExistingBooking {
	public function __construct(
		public int $resourceId,
		public int $start,
		public int $end,
	) {
	}
}
