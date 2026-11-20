<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar\Scheduling;

use RuntimeException;

/**
 * A calendar event that cannot become an Interspace reservation.
 */
final class UnsupportedInvitationException extends RuntimeException {
	/**
	 * @param string $reason a DeclineReason constant
	 */
	public function __construct(
		public readonly string $reason,
	) {
		parent::__construct("Unsupported room invitation: {$reason}");
	}
}
