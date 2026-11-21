<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation;

/**
 * A resource an accessory is bound to, with optional quantity limits per reservation.
 */
final readonly class AccessoryBinding {
	public function __construct(
		public int $resourceId,
		public ?int $minQuantity = null,
		public ?int $maxQuantity = null,
	) {
	}
}
