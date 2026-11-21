<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * What a custom attribute describes. The integer values are persisted and must never change.
 */
enum AttributeEntity: int {
	use KeyedEnum;

	/** A reservation series; values apply to all its occurrences. */
	case Reservation = 1;
	case Resource = 2;
	case ResourceType = 3;
}
