<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

use DateTimeImmutable;
use OCA\Interspace\Exception\ValidationException;

/**
 * Validated data for joining the waitlist of a booked time.
 */
final readonly class WaitlistInput {
	private const MAX_ID = PHP_INT_MAX;

	public function __construct(
		public int $resourceId,
		public DateTimeImmutable $start,
		public DateTimeImmutable $end,
	) {
	}

	/**
	 * @param array<array-key, mixed> $data
	 * @throws ValidationException listing every invalid field
	 */
	public static function fromArray(array $data): self {
		$input = new InputReader($data);
		$resourceId = $input->requiredInt('resourceId', 1, self::MAX_ID);
		$start = $input->requiredDateTime('start');
		$end = $input->requiredDateTime('end');
		if ($start !== null && $end !== null && $end <= $start) {
			$input->error('end', ReservationInput::CODE_END_BEFORE_START, 'The end must be after the start');
		}
		$input->throwIfInvalid();
		assert($start !== null && $end !== null);
		return new self($resourceId, $start, $end);
	}
}
