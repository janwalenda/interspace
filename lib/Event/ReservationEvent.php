<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Event;

use OCA\Interspace\Service\SeriesSnapshot;
use OCP\EventDispatcher\Event;

/**
 * Base class of all reservation events.
 */
abstract class ReservationEvent extends Event {
	/**
	 * @param SeriesSnapshot $snapshot the series after the change; for deletions the deleted part
	 * @param string $actorUid the user who made the change
	 */
	public function __construct(
		public readonly SeriesSnapshot $snapshot,
		public readonly string $actorUid,
	) {
		parent::__construct();
	}
}
