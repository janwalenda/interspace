<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar;

use OCA\Interspace\Service\SeriesSnapshot;

/**
 * Where a Nextcloud-visible Interspace calendar gets its reservations from.
 */
interface CalendarSource {
	/**
	 * @return list<SeriesSnapshot> series with their occurrences in [from, to)
	 */
	public function snapshots(int $from, int $to): array;
}
