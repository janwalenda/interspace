<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Area;

use InvalidArgumentException;

/**
 * A change would break the area tree: an unknown parent, a cycle or too many levels.
 */
final class InvalidAreaTreeException extends InvalidArgumentException {
	public const UNKNOWN_PARENT = 'unknown_parent';
	public const CYCLE = 'area_cycle';
	public const TOO_DEEP = 'area_too_deep';

	private function __construct(
		public readonly string $reason,
		string $message,
	) {
		parent::__construct($message);
	}

	public static function unknownParent(int $parentId): self {
		return new self(self::UNKNOWN_PARENT, "Area {$parentId} does not exist");
	}

	public static function cycle(): self {
		return new self(self::CYCLE, 'An area cannot be moved into itself or one of its sub-areas');
	}

	public static function tooDeep(int $maxDepth): self {
		return new self(self::TOO_DEEP, "Areas can be nested at most {$maxDepth} levels deep");
	}
}
