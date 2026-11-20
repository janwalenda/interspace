<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar\Scheduling;

use DateTimeImmutable;

/**
 * A room invitation as Interspace understands it: one start and end, repeated on further days at the
 * same local time.
 */
final readonly class Invitation {
	/**
	 * @param list<string> $furtherDates local dates (Y-m-d) of the occurrences after the first
	 */
	public function __construct(
		public string $uid,
		public int $sequence,
		public string $title,
		public ?string $description,
		public DateTimeImmutable $start,
		public DateTimeImmutable $end,
		public array $furtherDates,
	) {
	}

	/**
	 * The reservation request for one room.
	 *
	 * @return array<string, mixed> input for ReservationInput::fromArray()
	 */
	public function reservationInput(int $resourceId): array {
		$input = [
			'resourceIds' => [$resourceId],
			'title' => $this->title,
			'description' => $this->description,
			'start' => $this->start->format(DATE_ATOM),
			'end' => $this->end->format(DATE_ATOM),
		];
		if ($this->furtherDates !== []) {
			$input['recurrence'] = ['type' => 'custom', 'dates' => $this->furtherDates];
		}
		return $input;
	}
}
