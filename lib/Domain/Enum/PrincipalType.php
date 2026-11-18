<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * Kind of Nextcloud principal a permission is granted to.
 */
enum PrincipalType: int {
	use KeyedEnum;

	/** A Nextcloud user id. */
	case User = 1;
	/** A Nextcloud group id. */
	case Group = 2;
}
