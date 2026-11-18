<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation\Rule;

use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ReservationRule;
use OCA\Interspace\Domain\Validation\RuleViolation;

/**
 * Minimum and maximum duration of a single occurrence.
 */
final class DurationRule implements ReservationRule {
	public const CODE_TOO_SHORT = 'duration_too_short';
	public const CODE_TOO_LONG = 'duration_too_long';
	private const SECONDS_PER_MINUTE = 60;

	#[\Override]
	public function check(ReservationRequest $request): array {
		$violations = [];
		foreach ($request->resources as $resource) {
			foreach ($request->occurrences as $occurrence) {
				$minutes = intdiv($occurrence->end->getTimestamp() - $occurrence->start->getTimestamp(), self::SECONDS_PER_MINUTE);
				if ($resource->minDuration !== null && $minutes < $resource->minDuration) {
					$violations[] = new RuleViolation(self::CODE_TOO_SHORT, "{$resource->name} must be booked for at least {$resource->minDuration} minutes", $resource->id, $occurrence->start, ['minutes' => $resource->minDuration]);
					break;
				}
				if ($resource->maxDuration !== null && $minutes > $resource->maxDuration) {
					$violations[] = new RuleViolation(self::CODE_TOO_LONG, "{$resource->name} can be booked for at most {$resource->maxDuration} minutes", $resource->id, $occurrence->start, ['minutes' => $resource->maxDuration]);
					break;
				}
			}
		}
		return $violations;
	}
}
