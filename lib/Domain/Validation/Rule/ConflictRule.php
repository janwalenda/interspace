<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation\Rule;

use OCA\Interspace\Domain\Validation\ExistingBooking;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ReservationRule;
use OCA\Interspace\Domain\Validation\RuleViolation;

/**
 * Occurrences must not overlap existing bookings of the same resource, including the resource's
 * buffer time before and after each reservation.
 */
final class ConflictRule implements ReservationRule {
	public const CODE = 'conflict';
	private const SECONDS_PER_MINUTE = 60;

	#[\Override]
	public function check(ReservationRequest $request): array {
		$violations = [];
		foreach ($request->resources as $resource) {
			$buffer = ($resource->bufferTime ?? 0) * self::SECONDS_PER_MINUTE;
			$bookings = array_values(array_filter($request->existingBookings, static fn (ExistingBooking $booking): bool => $booking->resourceId === $resource->id));
			if ($bookings === []) {
				continue;
			}
			foreach ($request->occurrences as $occurrence) {
				$start = $occurrence->start->getTimestamp() - $buffer;
				$end = $occurrence->end->getTimestamp() + $buffer;
				foreach ($bookings as $booking) {
					if ($booking->start < $end && $booking->end > $start) {
						$violations[] = new RuleViolation(self::CODE, "{$resource->name} is already booked at this time", $resource->id, $occurrence->start);
						break;
					}
				}
			}
		}
		return $violations;
	}
}
