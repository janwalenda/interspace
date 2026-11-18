<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * Access level on a resource. Higher levels include the lower ones.
 */
enum PermissionLevel: int {
	use KeyedEnum;

	/** May see the resource and its occupancy. */
	case View = 1;
	/** May additionally create reservations. */
	case Book = 2;

	public function includes(self $required): bool {
		return $this->value >= $required->value;
	}
}
