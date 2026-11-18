<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Recurrence;

use DateTimeImmutable;

/**
 * One concrete occurrence of a reservation, in the schedule time zone; the end is exclusive.
 */
final readonly class Occurrence {
	public function __construct(
		public DateTimeImmutable $start,
		public DateTimeImmutable $end,
	) {
	}
}
