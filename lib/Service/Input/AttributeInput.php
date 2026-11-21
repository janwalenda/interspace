<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

use OCA\Interspace\Domain\Attribute\AttributeValidator;
use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCA\Interspace\Domain\Enum\AttributeType;
use OCA\Interspace\Exception\ValidationException;

/**
 * Validated data for creating or changing a custom attribute.
 */
final readonly class AttributeInput {
	public const MAX_LABEL_LENGTH = 255;
	public const MAX_PATTERN_LENGTH = 255;
	public const MAX_OPTION_LENGTH = 255;
	public const MAX_SORT_ORDER = 10_000;
	public const CODE_INVALID_PATTERN = 'invalid_pattern';
	public const CODE_OPTIONS_REQUIRED = 'options_required';
	public const CODE_DUPLICATE = 'duplicate';

	/**
	 * @param list<string> $options choices of a select attribute
	 */
	public function __construct(
		public AttributeEntity $entity,
		public AttributeType $type,
		public string $label,
		public bool $required,
		public ?string $pattern,
		public array $options,
		public bool $adminOnly,
		public int $sortOrder,
	) {
	}

	/**
	 * @param array<array-key, mixed> $data
	 * @throws ValidationException listing every invalid field
	 */
	public static function fromArray(array $data): self {
		$input = new InputReader($data);
		$entity = $input->requiredEnumKey('entity', AttributeEntity::class);
		$type = $input->requiredEnumKey('type', AttributeType::class);
		$label = $input->requiredString('label', self::MAX_LABEL_LENGTH);
		$required = $input->bool('required', false);
		$adminOnly = $input->bool('adminOnly', false);
		$sortOrder = $input->int('sortOrder', 0, -self::MAX_SORT_ORDER, self::MAX_SORT_ORDER);

		$pattern = $input->optionalString('pattern', self::MAX_PATTERN_LENGTH);
		if ($pattern !== null && $type !== null && !$type->supportsPattern()) {
			$pattern = null;
		}
		if ($pattern !== null && !AttributeValidator::isValidPattern($pattern)) {
			$input->error('pattern', self::CODE_INVALID_PATTERN, 'This is not a valid regular expression');
		}

		$options = [];
		if ($type === AttributeType::Select) {
			foreach ($input->stringList('options', self::MAX_OPTION_LENGTH) as $index => $option) {
				if (in_array($option, $options, true)) {
					$input->error("options.{$index}", self::CODE_DUPLICATE, "{$option} is listed more than once");
				}
				$options[] = $option;
			}
			if ($options === [] && !$input->hasErrors()) {
				$input->error('options', self::CODE_OPTIONS_REQUIRED, 'A select list needs at least one option');
			}
		}

		$input->throwIfInvalid();
		// Guaranteed by the checks above, which would have recorded errors otherwise.
		assert($entity instanceof AttributeEntity && $type instanceof AttributeType);
		return new self($entity, $type, $label, $required, $pattern, $options, $adminOnly, $sortOrder);
	}
}
