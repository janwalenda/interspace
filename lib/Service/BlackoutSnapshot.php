<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\Blackout;

/**
 * A blackout with its resources and number of occurrences.
 */
final readonly class BlackoutSnapshot {
	/**
	 * @param list<int> $resourceIds
	 */
	public function __construct(
		public Blackout $blackout,
		public array $resourceIds,
		public int $occurrences,
	) {
	}
}
