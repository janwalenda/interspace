<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation\Rule;

use OCA\Interspace\Domain\Validation\ExistingAccessoryBooking;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ReservationRule;
use OCA\Interspace\Domain\Validation\RuleViolation;

/**
 * Limited accessories must be in stock for every occurrence. Other reservations count with the
 * largest quantity they use at the same time during the occurrence, so bookings that follow each
 * other do not add up.
 */
final class AccessoryAvailabilityRule implements ReservationRule {
	public const CODE = 'accessory_unavailable';

	#[\Override]
	public function check(ReservationRequest $request): array {
		$violations = [];
		foreach ($request->accessories as $accessory) {
			if ($accessory->quantity === 0 || $accessory->available === null) {
				continue;
			}
			if ($accessory->quantity > $accessory->available) {
				$violations[] = self::violation($accessory->name, $accessory->available, null);
				continue;
			}
			$bookings = array_values(array_filter($request->accessoryBookings, static fn (ExistingAccessoryBooking $b): bool => $b->accessoryId === $accessory->id));
			foreach ($request->occurrences as $occurrence) {
				$inUse = self::peakUsage($bookings, $occurrence->start->getTimestamp(), $occurrence->end->getTimestamp());
				if ($inUse + $accessory->quantity > $accessory->available) {
					$violations[] = self::violation($accessory->name, max(0, $accessory->available - $inUse), $occurrence->start);
				}
			}
		}
		return $violations;
	}

	private static function violation(string $name, int $left, ?\DateTimeImmutable $occurrenceStart): RuleViolation {
		return new RuleViolation(self::CODE, "Only {$left} × {$name} available", null, $occurrenceStart, ['accessory' => $name, 'quantity' => $left]);
	}

	/**
	 * Largest quantity the bookings use at the same time within [start, end).
	 *
	 * @param list<ExistingAccessoryBooking> $bookings
	 */
	private static function peakUsage(array $bookings, int $start, int $end): int {
		$changes = [];
		foreach ($bookings as $booking) {
			if ($booking->start < $end && $booking->end > $start) {
				$changes[] = [max($booking->start, $start), $booking->quantity];
				$changes[] = [min($booking->end, $end), -$booking->quantity];
			}
		}
		// Ends sort before starts at the same moment, since end times are exclusive.
		usort($changes, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
		$current = 0;
		$peak = 0;
		foreach ($changes as [, $delta]) {
			$current += $delta;
			$peak = max($peak, $current);
		}
		return $peak;
	}
}
