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
 * The user needs booking permission on every resource.
 */
final class PermissionRule implements ReservationRule {
	public const CODE = 'not_permitted';

	#[\Override]
	public function check(ReservationRequest $request): array {
		$violations = [];
		foreach ($request->resources as $resource) {
			if (!in_array($resource->id, $request->bookableResourceIds, true)) {
				$violations[] = new RuleViolation(self::CODE, "You may not book {$resource->name}", $resource->id);
			}
		}
		return $violations;
	}
}
