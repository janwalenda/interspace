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
 * Reservations cannot start in the past.
 */
final class NotInPastRule implements ReservationRule {
	public const CODE = 'in_past';

	#[\Override]
	public function check(ReservationRequest $request): array {
		foreach ($request->occurrences as $occurrence) {
			if ($occurrence->start < $request->now) {
				return [new RuleViolation(self::CODE, 'The reservation starts in the past', null, $occurrence->start)];
			}
		}
		return [];
	}
}
