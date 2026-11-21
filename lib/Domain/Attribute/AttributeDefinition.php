<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Attribute;

use OCA\Interspace\Domain\Enum\AttributeType;

/**
 * A custom attribute as the validator needs it.
 */
final readonly class AttributeDefinition {
	/**
	 * @param string|null $pattern regular expression without delimiters, for text attributes
	 * @param list<string> $options choices of a select attribute
	 * @param bool $adminOnly only administrators see and change the value
	 */
	public function __construct(
		public int $id,
		public string $label,
		public AttributeType $type,
		public bool $required = false,
		public ?string $pattern = null,
		public array $options = [],
		public bool $adminOnly = false,
	) {
	}
}
