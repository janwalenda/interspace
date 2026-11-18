<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * What a Nextcloud group administers.
 */
enum AdminScope: int {
	/** The whole app. */
	case App = 1;
	/** One schedule and its resources. */
	case Schedule = 2;
	/** A single resource. */
	case Resource = 3;
}
