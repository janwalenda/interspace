<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Exception;

use OCA\Interspace\Domain\Validation\RuleViolation;
use RuntimeException;

/**
 * A reservation breaks booking rules, e.g. it conflicts with another reservation.
 */
final class RuleViolationException extends RuntimeException {
	/**
	 * @param non-empty-list<RuleViolation> $violations
	 */
	public function __construct(
		public readonly array $violations,
	) {
		parent::__construct(implode('; ', array_map(static fn (RuleViolation $v): string => $v->message, $violations)));
	}
}
