<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\CheckIn;

/**
 * A running occurrence on a resource that releases reservations without check-in.
 */
final readonly class ReleaseCandidate {
	/**
	 * @param int $autoReleaseAfter minutes after the start, the shortest of the booked resources
	 */
	public function __construct(
		public int $reservationId,
		public int $start,
		public int $end,
		public int $autoReleaseAfter,
	) {
	}
}
