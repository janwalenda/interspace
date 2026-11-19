<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar;

/**
 * Anonymized occupancy of one resource, used for its room calendar (free/busy).
 */
final readonly class ResourceCalendarSource implements CalendarSource {
	public function __construct(
		private CalendarData $data,
		private int $resourceId,
	) {
	}

	#[\Override]
	public function snapshots(int $from, int $to): array {
		return $this->data->forResource(null, $this->resourceId, $from, $to);
	}
}
