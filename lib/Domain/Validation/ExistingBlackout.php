<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation;

/**
 * A blackout occurrence of one resource, as UTC Unix timestamps.
 */
final readonly class ExistingBlackout {
	public function __construct(
		public int $resourceId,
		public int $start,
		public int $end,
		public string $title,
	) {
	}
}
