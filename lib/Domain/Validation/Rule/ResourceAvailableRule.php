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
 * Only resources with status "available" can be booked.
 */
final class ResourceAvailableRule implements ReservationRule {
	public const CODE = 'resource_unavailable';

	#[\Override]
	public function check(ReservationRequest $request): array {
		$violations = [];
		foreach ($request->resources as $resource) {
			if (!$resource->status->isBookable()) {
				$violations[] = new RuleViolation(self::CODE, "{$resource->name} cannot be booked at the moment", $resource->id);
			}
		}
		return $violations;
	}
}
