<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Event;

use OCA\Interspace\Service\SeriesSnapshot;

/**
 * Dispatched after an administrator rejected a pending reservation series.
 */
final class ReservationRejectedEvent extends ReservationEvent {
	public function __construct(
		SeriesSnapshot $snapshot,
		string $actorUid,
		public readonly ?string $reason,
	) {
		parent::__construct($snapshot, $actorUid);
	}
}
