<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Exception;

use RuntimeException;

/**
 * Input failed validation; carries every error found, not only the first.
 */
final class ValidationException extends RuntimeException {
	/**
	 * @param non-empty-list<ValidationError> $errors
	 */
	public function __construct(
		public readonly array $errors,
	) {
		parent::__construct(implode('; ', array_map(static fn (ValidationError $e): string => "{$e->field}: {$e->message}", $errors)));
	}

	public static function single(string $field, string $code, string $message): self {
		return new self([new ValidationError($field, $code, $message)]);
	}
}
