<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Attribute;

/**
 * Result of validating attribute values.
 */
final readonly class AttributeCheck {
	/**
	 * @param array<int, string> $values stored form of the valid, non-empty values, keyed by attribute ID
	 * @param list<AttributeError> $errors
	 */
	public function __construct(
		public array $values,
		public array $errors,
	) {
	}
}
