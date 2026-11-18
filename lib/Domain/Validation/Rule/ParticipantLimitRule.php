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
 * Limits participants, invitees and guests (the owner is not counted), like LibreBooking.
 */
final class ParticipantLimitRule implements ReservationRule {
	public const CODE = 'too_many_participants';

	#[\Override]
	public function check(ReservationRequest $request): array {
		$violations = [];
		foreach ($request->resources as $resource) {
			if ($resource->maxParticipants !== null && $request->participantCount > $resource->maxParticipants) {
				$violations[] = new RuleViolation(self::CODE, "{$resource->name} allows at most {$resource->maxParticipants} participants", $resource->id, null, ['max' => $resource->maxParticipants]);
			}
		}
		return $violations;
	}
}
