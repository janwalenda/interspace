<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

/**
 * How many of an accessory a reservation books for each of its occurrences.
 */
final readonly class AccessoryQuantity {
	public function __construct(
		public int $accessoryId,
		public int $quantity,
	) {
	}
}
