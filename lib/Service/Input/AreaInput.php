<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

use OCA\Interspace\Exception\ValidationException;

/**
 * Validated data for creating or updating an area.
 */
final readonly class AreaInput {
	public const MAX_NAME_LENGTH = 255;
	public const MAX_SORT_ORDER = 1_000_000;
	private const MAX_ID = PHP_INT_MAX;

	public function __construct(
		public string $name,
		public ?string $description,
		public ?int $parentId,
		public int $sortOrder,
	) {
	}

	/**
	 * @param array<array-key, mixed> $data
	 * @throws ValidationException listing every invalid field
	 */
	public static function fromArray(array $data): self {
		$input = new InputReader($data);
		$name = $input->requiredString('name', self::MAX_NAME_LENGTH);
		$description = $input->optionalString('description');
		$parentId = $input->optionalInt('parentId', 1, self::MAX_ID);
		$sortOrder = $input->int('sortOrder', 0, -self::MAX_SORT_ORDER, self::MAX_SORT_ORDER);
		$input->throwIfInvalid();
		return new self($name, $description, $parentId, $sortOrder);
	}
}
