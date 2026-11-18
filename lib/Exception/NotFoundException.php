<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Exception;

use RuntimeException;

/**
 * The requested entity does not exist (or is not visible to the current user).
 */
final class NotFoundException extends RuntimeException {
	public static function entity(string $entity, int|string $id): self {
		return new self("{$entity} {$id} not found");
	}
}
