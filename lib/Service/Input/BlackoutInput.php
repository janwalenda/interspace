<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

use DateTimeImmutable;
use OCA\Interspace\Domain\Enum\BlackoutConflictMode;
use OCA\Interspace\Domain\Recurrence\InvalidRecurrenceException;
use OCA\Interspace\Domain\Recurrence\RecurrenceRule;
use OCA\Interspace\Exception\ValidationException;

/**
 * Validated data for creating or changing a blackout.
 */
final readonly class BlackoutInput {
	public const MAX_TITLE_LENGTH = 255;
	private const MAX_ID = PHP_INT_MAX;

	/**
	 * @param non-empty-list<int> $resourceIds
	 */
	public function __construct(
		public array $resourceIds,
		public string $title,
		public DateTimeImmutable $start,
		public DateTimeImmutable $end,
		public ?RecurrenceRule $recurrence,
		public BlackoutConflictMode $conflicts,
	) {
	}

	/**
	 * @param array<array-key, mixed> $data
	 * @throws ValidationException listing every invalid field
	 */
	public static function fromArray(array $data): self {
		$input = new InputReader($data);
		$resourceIds = array_values(array_unique($input->intList('resourceIds', 1, self::MAX_ID)));
		if ($resourceIds === [] && !$input->hasErrors()) {
			$input->error('resourceIds', InputReader::CODE_REQUIRED, 'At least one resource is required');
		}
		$title = $input->requiredString('title', self::MAX_TITLE_LENGTH);
		$start = $input->requiredDateTime('start');
		$end = $input->requiredDateTime('end');
		if ($start !== null && $end !== null && $end <= $start) {
			$input->error('end', ReservationInput::CODE_END_BEFORE_START, 'The end must be after the start');
		}
		$recurrence = null;
		$recurrenceData = $input->optionalObject('recurrence');
		if ($recurrenceData !== null) {
			try {
				$recurrence = RecurrenceRule::fromArray($recurrenceData);
			} catch (InvalidRecurrenceException $e) {
				$input->error('recurrence', ReservationInput::CODE_INVALID_RECURRENCE, $e->getMessage());
			}
		}
		$conflicts = $input->optionalEnumKey('conflicts', BlackoutConflictMode::class) ?? BlackoutConflictMode::Keep;

		$input->throwIfInvalid();
		assert($resourceIds !== [] && $start !== null && $end !== null);
		return new self($resourceIds, $title, $start, $end, $recurrence, $conflicts);
	}
}
