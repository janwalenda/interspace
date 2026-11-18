<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * Availability of a resource. The integer values are persisted and must never change.
 */
enum ResourceStatus: int {
	use KeyedEnum;

	/** Visible and bookable. */
	case Available = 1;
	/** Visible but not bookable, e.g. under maintenance. */
	case Unavailable = 2;
	/** Only visible to administrators. */
	case Hidden = 3;

	public function isBookable(): bool {
		return $this === self::Available;
	}
}
