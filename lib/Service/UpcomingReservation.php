<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Db\ReservationSeries;

/**
 * An occurrence the user will attend, with its series and the names of the booked resources.
 */
final readonly class UpcomingReservation {
	/**
	 * @param list<string> $resourceNames
	 */
	public function __construct(
		public Reservation $reservation,
		public ReservationSeries $series,
		public array $resourceNames,
	) {
	}
}
