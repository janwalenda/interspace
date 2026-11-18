<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Domain\Enum\ReservationStatus;

/**
 * An occurrence as seen by a user browsing a schedule. Details are null when the user may not see them.
 */
final readonly class OccupancyEntry {
	/**
	 * @param list<int> $resourceIds the requested resources this occurrence occupies
	 */
	public function __construct(
		public int $reservationId,
		public int $seriesId,
		public array $resourceIds,
		public int $start,
		public int $end,
		public ReservationStatus $status,
		public bool $isRecurring,
		public ?string $reference,
		public ?string $title,
		public ?string $ownerUid,
		public bool $isOwner,
		public bool $canEdit,
	) {
	}
}
