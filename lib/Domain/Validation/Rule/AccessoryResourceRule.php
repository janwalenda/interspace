<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation\Rule;

use OCA\Interspace\Domain\Validation\AccessoryBinding;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ReservationRule;
use OCA\Interspace\Domain\Validation\ResourceConstraints;
use OCA\Interspace\Domain\Validation\RuleViolation;

/**
 * Bound accessories go only with their resources, within the quantity limits of each booked resource.
 */
final class AccessoryResourceRule implements ReservationRule {
	public const CODE_NOT_OFFERED = 'accessory_not_offered';
	public const CODE_TOO_FEW = 'accessory_too_few';
	public const CODE_TOO_MANY = 'accessory_too_many';

	#[\Override]
	public function check(ReservationRequest $request): array {
		$names = [];
		foreach ($request->resources as $resource) {
			$names[$resource->id] = $resource->name;
		}
		$violations = [];
		foreach ($request->accessories as $accessory) {
			if ($accessory->bindings === []) {
				continue;
			}
			$applicable = array_values(array_filter($accessory->bindings, static fn (AccessoryBinding $b): bool => isset($names[$b->resourceId])));
			if ($applicable === []) {
				if ($accessory->quantity > 0) {
					$resourceNames = implode(', ', array_map(static fn (ResourceConstraints $r): string => $r->name, $request->resources));
					$violations[] = new RuleViolation(self::CODE_NOT_OFFERED, "{$accessory->name} cannot be booked with {$resourceNames}", null, null, ['accessory' => $accessory->name]);
				}
				continue;
			}
			foreach ($applicable as $binding) {
				$resource = $names[$binding->resourceId];
				if ($binding->minQuantity !== null && $accessory->quantity < $binding->minQuantity) {
					$violations[] = new RuleViolation(self::CODE_TOO_FEW, "{$resource} needs at least {$binding->minQuantity} × {$accessory->name}", $binding->resourceId, null, ['accessory' => $accessory->name, 'quantity' => $binding->minQuantity]);
				} elseif ($binding->maxQuantity !== null && $accessory->quantity > $binding->maxQuantity) {
					$violations[] = new RuleViolation(self::CODE_TOO_MANY, "{$resource} allows at most {$binding->maxQuantity} × {$accessory->name}", $binding->resourceId, null, ['accessory' => $accessory->name, 'quantity' => $binding->maxQuantity]);
				}
			}
		}
		return $violations;
	}
}
