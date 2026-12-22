<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * What an administrator (a Nextcloud user or group) administers.
 */
enum AdminScope: int {
	use KeyedEnum;

	/** The whole app. */
	case App = 1;
	/** One schedule and its resources. */
	case Schedule = 2;
	/** A single resource. */
	case Resource = 3;
	/** An area with its sub-areas, schedules and resources. */
	case Area = 4;

	/**
	 * Whether assignments of this scope refer to an area, schedule or resource id.
	 */
	public function needsScopeId(): bool {
		return $this !== self::App;
	}
}
