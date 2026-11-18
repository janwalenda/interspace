<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation;

use DateTimeImmutable;

/**
 * A broken rule. `code` is stable for clients to translate; `message` is English.
 */
final readonly class RuleViolation {
	/**
	 * @param array<string, int|string> $parameters values for client-side message templates
	 */
	public function __construct(
		public string $code,
		public string $message,
		public ?int $resourceId = null,
		public ?DateTimeImmutable $occurrenceStart = null,
		public array $parameters = [],
	) {
	}
}
