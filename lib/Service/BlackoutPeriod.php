<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

/**
 * One blackout occurrence as shown in the schedule.
 */
final readonly class BlackoutPeriod {
	/**
	 * @param list<int> $resourceIds
	 */
	public function __construct(
		public int $blackoutId,
		public string $title,
		public int $start,
		public int $end,
		public array $resourceIds,
	) {
	}
}
