<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * Stable snake_case keys for enum cases, used in the API instead of the persisted integers.
 */
trait KeyedEnum {
	/**
	 * E.g. "available" for Available, "monthly_by_day" for MonthlyByDay.
	 */
	public function key(): string {
		return strtolower((string)preg_replace('/(?<!^)[A-Z]/', '_$0', $this->name));
	}

	public static function fromKey(string $key): ?self {
		foreach (self::cases() as $case) {
			if ($case->key() === $key) {
				return $case;
			}
		}
		return null;
	}

	/**
	 * @return list<string>
	 */
	public static function keys(): array {
		return array_map(static fn (self $case): string => $case->key(), self::cases());
	}
}
