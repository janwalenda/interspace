<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * Kind of value a custom attribute holds. The integer values are persisted and must never change.
 */
enum AttributeType: int {
	use KeyedEnum;

	/** Single line of text. */
	case Text = 1;
	/** Text with line breaks. */
	case Multiline = 2;
	/** One of a list of options. */
	case Select = 3;
	case Checkbox = 4;
	/** A calendar date (YYYY-MM-DD). */
	case Date = 5;

	/**
	 * Whether a regular expression can restrict the value.
	 */
	public function supportsPattern(): bool {
		return $this === self::Text || $this === self::Multiline;
	}
}
