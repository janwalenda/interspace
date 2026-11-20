<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

/**
 * An existing reservation occurrence that a blackout covers.
 */
final readonly class BlackoutConflict {
	/**
	 * @param list<int> $resourceIds affected resources of the occurrence
	 */
	public function __construct(
		public int $reservationId,
		public int $seriesId,
		public string $title,
		public string $ownerUid,
		public int $start,
		public int $end,
		public array $resourceIds,
	) {
	}
}
