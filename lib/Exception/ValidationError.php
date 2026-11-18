<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Exception;

/**
 * One invalid input field. `code` is stable and meant for clients to translate; `message` is English.
 */
final readonly class ValidationError {
	public function __construct(
		public string $field,
		public string $code,
		public string $message,
	) {
	}

	/**
	 * @return array{field: string, code: string, message: string}
	 */
	public function toArray(): array {
		return ['field' => $this->field, 'code' => $this->code, 'message' => $this->message];
	}
}
