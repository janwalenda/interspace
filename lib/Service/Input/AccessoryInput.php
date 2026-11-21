<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

use OCA\Interspace\Exception\ValidationException;

/**
 * Validated data for creating or changing an accessory.
 */
final readonly class AccessoryInput {
	public const MAX_NAME_LENGTH = 255;
	public const MAX_QUANTITY = 1_000_000;
	public const CODE_MIN_GREATER_THAN_MAX = 'min_greater_than_max';
	public const CODE_DUPLICATE = 'duplicate';
	private const MAX_ID = PHP_INT_MAX;

	/**
	 * @param int|null $quantity stock; null means unlimited
	 * @param list<AccessoryResourceInput> $resources resources it goes with; empty means every resource
	 */
	public function __construct(
		public string $name,
		public ?string $description,
		public ?int $quantity,
		public array $resources,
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
		$quantity = $input->optionalInt('quantity', 0, self::MAX_QUANTITY);

		$resources = [];
		$seen = [];
		foreach ($input->listOfObjects('resources') as $index => $item) {
			$binding = new InputReader($item, "resources.{$index}.");
			$resourceId = $binding->requiredInt('resourceId', 1, self::MAX_ID);
			$min = $binding->optionalInt('minQuantity', 0, self::MAX_QUANTITY);
			$max = $binding->optionalInt('maxQuantity', 1, self::MAX_QUANTITY);
			if ($min !== null && $max !== null && $min > $max) {
				$binding->error('maxQuantity', self::CODE_MIN_GREATER_THAN_MAX, 'The maximum must not be smaller than the minimum');
			}
			if (isset($seen[$resourceId])) {
				$binding->error('resourceId', self::CODE_DUPLICATE, "Resource {$resourceId} is listed more than once");
			}
			$seen[$resourceId] = true;
			$input->merge($binding);
			if (!$binding->hasErrors()) {
				$resources[] = new AccessoryResourceInput($resourceId, $min === 0 ? null : $min, $max);
			}
		}

		$input->throwIfInvalid();
		return new self($name, $description, $quantity, $resources);
	}
}
