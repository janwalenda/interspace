<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation;

use DateTimeImmutable;
use OCA\Interspace\Domain\Recurrence\Occurrence;

/**
 * Everything the rules need to judge a reservation, prepared by the reservation service.
 */
final readonly class ReservationRequest {
	/**
	 * @param non-empty-list<Occurrence> $occurrences all occurrences of the series
	 * @param non-empty-list<ResourceConstraints> $resources the booked resources
	 * @param list<int> $bookableResourceIds resources the user may book
	 * @param list<ExistingBooking> $existingBookings blocking bookings near the occurrences, excluding the series itself
	 * @param int $participantCount participants, invitees and guests besides the owner
	 * @param list<ExistingBlackout> $blackouts blackout occurrences of the resources near the occurrences
	 * @param list<RequestedAccessory> $accessories requested accessories and those the resources require
	 * @param list<ExistingAccessoryBooking> $accessoryBookings blocking uses of these accessories near the occurrences, excluding the series itself
	 * @param list<QuotaLimit> $quotas quotas that apply to the owner
	 * @param list<OwnerBooking> $ownerBookings other reservations of the owner around the occurrences
	 */
	public function __construct(
		public array $occurrences,
		public array $resources,
		public DateTimeImmutable $now,
		public array $bookableResourceIds,
		public array $existingBookings,
		public int $participantCount = 0,
		public array $blackouts = [],
		public array $accessories = [],
		public array $accessoryBookings = [],
		public array $quotas = [],
		public array $ownerBookings = [],
	) {
	}
}
