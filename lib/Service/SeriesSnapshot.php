<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\Participant;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Db\ReservationSeries;
use OCA\Interspace\Db\SeriesAccessory;
use OCA\Interspace\Domain\Enum\ParticipantRole;

/**
 * A reservation series with its occurrences, booked resources, participants, accessories and custom attributes.
 */
final readonly class SeriesSnapshot {
	/**
	 * @param list<Reservation> $reservations ordered by start
	 * @param list<int> $resourceIds
	 * @param list<Participant> $participants
	 * @param list<SeriesAccessory> $accessories ordered by accessory
	 * @param array<int, string> $attributes stored custom attribute values keyed by attribute ID
	 */
	public function __construct(
		public ReservationSeries $series,
		public array $reservations,
		public array $resourceIds,
		public array $participants,
		public array $accessories = [],
		public array $attributes = [],
	) {
	}

	public function isOwner(string $userId): bool {
		return $this->series->getOwnerUid() === $userId;
	}

	/**
	 * Owner, participant or invitee.
	 */
	public function involves(string $userId): bool {
		if ($this->isOwner($userId)) {
			return true;
		}
		foreach ($this->participants as $participant) {
			if ($participant->getUserId() === $userId) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return list<Participant>
	 */
	public function participantsWithRole(ParticipantRole $role): array {
		return array_values(array_filter($this->participants, static fn (Participant $p): bool => $p->getParticipantRole() === $role));
	}
}
