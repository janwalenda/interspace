<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Attribute;

/**
 * An invalid value of one attribute. `code` is stable for clients; `message` is English.
 */
final readonly class AttributeError {
	public function __construct(
		public int $attributeId,
		public string $code,
		public string $message,
	) {
	}
}
