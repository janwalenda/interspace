<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

/**
 * When to remind the people of a reservation, in minutes before its start and end; null for none.
 */
final readonly class Reminders {
	public const MAX_BEFORE_START = 7 * 24 * 60;
	public const MAX_BEFORE_END = 24 * 60;

	public function __construct(
		public ?int $beforeStart,
		public ?int $beforeEnd,
	) {
	}
}
