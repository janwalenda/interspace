<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\Reservation;

/**
 * One occurrence together with the series it belongs to.
 */
final readonly class SelectedReservation {
	/**
	 * @param int $index position of the occurrence within the series, 0 = first
	 */
	public function __construct(
		public Reservation $reservation,
		public SeriesSnapshot $snapshot,
		public int $index,
	) {
	}
}
