<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation;

use DateTimeZone;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Enum\QuotaPeriod;
use OCA\Interspace\Domain\Enum\QuotaUnit;

/**
 * A quota that applies to the owner of a reservation.
 */
final readonly class QuotaLimit {
	/**
	 * @param positive-int $amount hours or number of reservations per period
	 * @param list<int> $resourceIds resources whose bookings count; empty for all resources
	 */
	public function __construct(
		public int $id,
		public QuotaUnit $unit,
		public int $amount,
		public QuotaPeriod $period,
		public array $resourceIds,
		public DateTimeZone $timeZone,
		public IsoWeekday $weekStart,
	) {
	}

	/**
	 * @param list<int> $resourceIds resources of a reservation
	 */
	public function covers(array $resourceIds): bool {
		return $this->resourceIds === [] || array_intersect($this->resourceIds, $resourceIds) !== [];
	}
}
