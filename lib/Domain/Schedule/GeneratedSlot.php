<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Schedule;

use DateTimeImmutable;

/**
 * A concrete slot on a calendar day, in the schedule time zone; the end is exclusive.
 */
final readonly class GeneratedSlot {
	public function __construct(
		public DateTimeImmutable $start,
		public DateTimeImmutable $end,
		public bool $bookable,
		public ?string $label,
	) {
	}
}
