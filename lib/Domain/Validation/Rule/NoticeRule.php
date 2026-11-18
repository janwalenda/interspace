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
 * Minimum and maximum notice: how far in advance a resource must or may be booked.
 */
final class NoticeRule implements ReservationRule {
	public const CODE_TOO_SHORT = 'notice_too_short';
	public const CODE_TOO_LONG = 'notice_too_long';
	private const SECONDS_PER_MINUTE = 60;

	#[\Override]
	public function check(ReservationRequest $request): array {
		$violations = [];
		$now = $request->now->getTimestamp();
		foreach ($request->resources as $resource) {
			if ($resource->minNotice !== null) {
				foreach ($request->occurrences as $occurrence) {
					if ($occurrence->start->getTimestamp() - $now < $resource->minNotice * self::SECONDS_PER_MINUTE) {
						$violations[] = new RuleViolation(self::CODE_TOO_SHORT, "{$resource->name} must be booked at least {$resource->minNotice} minutes in advance", $resource->id, $occurrence->start, ['minutes' => $resource->minNotice]);
						break;
					}
				}
			}
			if ($resource->maxNotice !== null) {
				foreach ($request->occurrences as $occurrence) {
					if ($occurrence->start->getTimestamp() - $now > $resource->maxNotice * self::SECONDS_PER_MINUTE) {
						$violations[] = new RuleViolation(self::CODE_TOO_LONG, "{$resource->name} can be booked at most {$resource->maxNotice} minutes in advance", $resource->id, $occurrence->start, ['minutes' => $resource->maxNotice]);
						break;
					}
				}
			}
		}
		return $violations;
	}
}
