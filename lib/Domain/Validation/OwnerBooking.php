<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation;

/**
 * Another reservation occurrence of the same owner (UTC Unix timestamps, end exclusive).
 */
final readonly class OwnerBooking {
	/**
	 * @param list<int> $resourceIds
	 */
	public function __construct(
		public int $start,
		public int $end,
		public array $resourceIds,
	) {
	}
}
