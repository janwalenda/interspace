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

	/**
	 * Stable lowercase key used in the API, e.g. "schedule".
	 */
	public function key(): string {
		return strtolower($this->name);
	}

	public static function fromKey(string $key): ?self {
		foreach (self::cases() as $scope) {
			if ($scope->key() === $key) {
				return $scope;
			}
		}
		return null;
	}

	/**
	 * Whether assignments of this scope refer to a schedule or resource id.
	 */
	public function needsScopeId(): bool {
		return $this !== self::App;
	}
}
