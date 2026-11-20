<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation\Rule;

use OCA\Interspace\Domain\Validation\ExistingBlackout;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ReservationRule;
use OCA\Interspace\Domain\Validation\RuleViolation;

/**
 * Occurrences must not overlap a blackout of the booked resources.
 */
final class BlackoutRule implements ReservationRule {
	public const CODE = 'blackout';

	#[\Override]
	public function check(ReservationRequest $request): array {
		$violations = [];
		foreach ($request->resources as $resource) {
			$blackouts = array_values(array_filter($request->blackouts, static fn (ExistingBlackout $b): bool => $b->resourceId === $resource->id));
			foreach ($request->occurrences as $occurrence) {
				$start = $occurrence->start->getTimestamp();
				$end = $occurrence->end->getTimestamp();
				foreach ($blackouts as $blackout) {
					if ($blackout->start < $end && $blackout->end > $start) {
						$violations[] = new RuleViolation(self::CODE, "{$resource->name} is not available: {$blackout->title}", $resource->id, $occurrence->start, ['title' => $blackout->title]);
						break;
					}
				}
			}
		}
		return $violations;
	}
}
