<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\CheckIn;

/**
 * Check-in status of an occurrence as one user sees it.
 */
final readonly class CheckInState {
	public function __construct(
		public ?int $checkedInAt,
		public ?int $checkedOutAt,
		public ?int $releaseAt,
		public bool $canCheckIn,
		public bool $canCheckOut,
	) {
	}
}
