<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

/**
 * A saved blackout and what happened to the reservations it covers.
 */
final readonly class BlackoutResult {
	/**
	 * @param list<BlackoutConflict> $cancelled occurrences that were cancelled
	 * @param list<BlackoutConflict> $kept occurrences that were kept
	 */
	public function __construct(
		public BlackoutSnapshot $snapshot,
		public array $cancelled,
		public array $kept,
	) {
	}
}
