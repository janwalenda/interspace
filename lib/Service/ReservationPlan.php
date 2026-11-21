<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use DateTimeZone;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Domain\Recurrence\Occurrence;

/**
 * A validated reservation, ready to be persisted.
 */
final readonly class ReservationPlan {
	/**
	 * @param non-empty-list<BookableResource> $resources
	 * @param non-empty-list<Occurrence> $occurrences
	 * @param array<int, string> $attributes validated custom attribute values
	 */
	public function __construct(
		public array $resources,
		public array $occurrences,
		public ReservationStatus $status,
		public DateTimeZone $timeZone,
		public array $attributes = [],
	) {
	}
}
