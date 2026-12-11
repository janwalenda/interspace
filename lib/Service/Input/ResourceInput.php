<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Exception\ValidationException;

/**
 * Validated data for creating or updating a resource. Durations and notice periods are minutes.
 */
final readonly class ResourceInput {
	public const MAX_NAME_LENGTH = 255;
	public const MAX_DURATION = 525_600;
	public const MAX_NOTICE = 5_256_000;
	public const MAX_BUFFER = 1_440;
	public const MAX_PARTICIPANTS = 10_000;
	public const MAX_SORT_ORDER = 10_000;
	public const CODE_NEEDS_CHECK_IN = 'needs_check_in';
	public const CODE_MIN_GREATER_THAN_MAX = 'min_greater_than_max';
	public const CODE_INVALID_COLOR = 'invalid_color';
	private const COLOR_PATTERN = '/^#[0-9a-fA-F]{6}$/';
	private const MAX_ID = PHP_INT_MAX;

	public function __construct(
		public int $scheduleId,
		public ?int $typeId,
		public ?int $groupId,
		public string $name,
		public ?string $description,
		public ?string $location,
		public ResourceStatus $status,
		public ?string $statusReason,
		public ?int $minDuration,
		public ?int $maxDuration,
		public ?int $minNotice,
		public ?int $maxNotice,
		public ?int $bufferTime,
		public ?int $maxParticipants,
		public bool $allowMultiDay,
		public bool $requiresApproval,
		public ?string $color,
		public ?int $sortOrder,
		public bool $requiresCheckIn = false,
		public ?int $autoReleaseAfter = null,
	) {
	}

	/**
	 * @param array<array-key, mixed> $data
	 * @throws ValidationException listing every invalid field
	 */
	public static function fromArray(array $data): self {
		$input = new InputReader($data);
		$scheduleId = $input->requiredInt('scheduleId', 1, self::MAX_ID);
		$typeId = $input->optionalInt('typeId', 1, self::MAX_ID);
		$groupId = $input->optionalInt('groupId', 1, self::MAX_ID);
		$name = $input->requiredString('name', self::MAX_NAME_LENGTH);
		$description = $input->optionalString('description');
		$location = $input->optionalString('location', self::MAX_NAME_LENGTH);
		$status = $input->optionalEnumKey('status', ResourceStatus::class) ?? ResourceStatus::Available;
		$statusReason = $input->optionalString('statusReason', self::MAX_NAME_LENGTH);
		$minDuration = $input->optionalInt('minDuration', 1, self::MAX_DURATION);
		$maxDuration = $input->optionalInt('maxDuration', 1, self::MAX_DURATION);
		$minNotice = $input->optionalInt('minNotice', 0, self::MAX_NOTICE);
		$maxNotice = $input->optionalInt('maxNotice', 0, self::MAX_NOTICE);
		$bufferTime = $input->optionalInt('bufferTime', 0, self::MAX_BUFFER);
		$maxParticipants = $input->optionalInt('maxParticipants', 0, self::MAX_PARTICIPANTS);
		$allowMultiDay = $input->bool('allowMultiDay', false);
		$requiresApproval = $input->bool('requiresApproval', false);
		$requiresCheckIn = $input->bool('requiresCheckIn', false);
		$autoReleaseAfter = $input->optionalInt('autoReleaseAfter', 1, self::MAX_DURATION);
		if ($autoReleaseAfter !== null && !$requiresCheckIn) {
			$input->error('autoReleaseAfter', self::CODE_NEEDS_CHECK_IN, 'Reservations can only be released automatically if the resource requires check-in');
		}
		$color = $input->optionalString('color');
		$sortOrder = $input->optionalInt('sortOrder', -self::MAX_SORT_ORDER, self::MAX_SORT_ORDER);

		if ($color !== null && preg_match(self::COLOR_PATTERN, $color) !== 1) {
			$input->error('color', self::CODE_INVALID_COLOR, 'A color like #0082c9 is expected');
		}
		if ($minDuration !== null && $maxDuration !== null && $minDuration > $maxDuration) {
			$input->error('maxDuration', self::CODE_MIN_GREATER_THAN_MAX, 'The maximum duration must not be shorter than the minimum duration');
		}
		if ($minNotice !== null && $maxNotice !== null && $minNotice > $maxNotice) {
			$input->error('maxNotice', self::CODE_MIN_GREATER_THAN_MAX, 'The maximum notice must not be shorter than the minimum notice');
		}

		$input->throwIfInvalid();
		return new self(
			$scheduleId, $typeId, $groupId, $name, $description, $location, $status, $statusReason,
			$minDuration, $maxDuration, $minNotice, $maxNotice, $bufferTime, $maxParticipants,
			$allowMultiDay, $requiresApproval, $color === null ? null : strtolower($color), $sortOrder,
			$requiresCheckIn, $autoReleaseAfter,
		);
	}
}
