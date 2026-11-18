<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * Which occurrences of a series an update or deletion applies to.
 */
enum ChangeScope: int {
	use KeyedEnum;

	/** Only the selected occurrence; on update it becomes a series of its own. */
	case This = 1;
	/** The selected occurrence and all later ones; on update the series is split. */
	case Future = 2;
	/** The whole series. */
	case All = 3;
}
