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
 * Unless allowed, an occurrence must end on the local day it starts (ending at midnight counts as the same day).
 */
final class MultiDayRule implements ReservationRule {
	public const CODE = 'multi_day_not_allowed';
	private const DATE_FORMAT = 'Y-m-d';

	#[\Override]
	public function check(ReservationRequest $request): array {
		$violations = [];
		foreach ($request->resources as $resource) {
			if ($resource->allowMultiDay) {
				continue;
			}
			foreach ($request->occurrences as $occurrence) {
				$startDay = $occurrence->start->setTimezone($resource->timeZone)->format(self::DATE_FORMAT);
				$lastDay = $occurrence->end->modify('-1 second')->setTimezone($resource->timeZone)->format(self::DATE_FORMAT);
				if ($startDay !== $lastDay) {
					$violations[] = new RuleViolation(self::CODE, "{$resource->name} cannot be booked across several days", $resource->id, $occurrence->start);
					break;
				}
			}
		}
		return $violations;
	}
}
