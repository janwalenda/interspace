<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

use OCA\Interspace\Domain\Enum\QuotaPeriod;
use OCA\Interspace\Domain\Enum\QuotaUnit;
use OCA\Interspace\Exception\ValidationException;

/**
 * Validated data for creating or changing a quota.
 */
final readonly class QuotaInput {
	public const CODE_SCOPE = 'invalid_scope';
	public const MAX_AMOUNT = 100_000;
	private const MAX_ID = PHP_INT_MAX;
	private const MAX_GROUP_LENGTH = 64;

	/**
	 * @param positive-int $amount
	 */
	public function __construct(
		public QuotaUnit $unit,
		public int $amount,
		public QuotaPeriod $period,
		public ?string $groupId,
		public ?int $scheduleId,
		public ?int $resourceId,
	) {
	}

	/**
	 * @param array<array-key, mixed> $data
	 * @throws ValidationException listing every invalid field
	 */
	public static function fromArray(array $data): self {
		$input = new InputReader($data);
		$unit = $input->requiredEnumKey('unit', QuotaUnit::class);
		$amount = $input->requiredInt('amount', 1, self::MAX_AMOUNT);
		$period = $input->requiredEnumKey('period', QuotaPeriod::class);
		$groupId = $input->optionalString('groupId', self::MAX_GROUP_LENGTH);
		$scheduleId = $input->optionalInt('scheduleId', 1, self::MAX_ID);
		$resourceId = $input->optionalInt('resourceId', 1, self::MAX_ID);
		if ($scheduleId !== null && $resourceId !== null) {
			$input->error('resourceId', self::CODE_SCOPE, 'A quota applies to one schedule or one resource, not both');
		}
		$input->throwIfInvalid();
		assert($unit instanceof QuotaUnit && $period instanceof QuotaPeriod && $amount >= 1);
		return new self($unit, $amount, $period, $groupId === '' ? null : $groupId, $scheduleId, $resourceId);
	}
}
