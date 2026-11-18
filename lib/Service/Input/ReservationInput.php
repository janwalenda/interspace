<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

use DateTimeImmutable;
use OCA\Interspace\Domain\Recurrence\InvalidRecurrenceException;
use OCA\Interspace\Domain\Recurrence\RecurrenceRule;
use OCA\Interspace\Exception\ValidationException;

/**
 * Validated data for creating or changing a reservation (series).
 */
final readonly class ReservationInput {
	public const MAX_TITLE_LENGTH = 255;
	public const MAX_USER_ID_LENGTH = 64;
	public const MAX_EMAIL_LENGTH = 255;
	public const CODE_END_BEFORE_START = 'end_before_start';
	public const CODE_INVALID_RECURRENCE = 'invalid_recurrence';
	public const CODE_INVALID_EMAIL = 'invalid_email';
	public const CODE_DUPLICATE = 'duplicate';
	private const MAX_ID = PHP_INT_MAX;

	/**
	 * @param non-empty-list<int> $resourceIds
	 * @param list<string> $participants Nextcloud user ids taking part
	 * @param list<string> $invitees Nextcloud user ids invited
	 * @param list<GuestInput> $guests external guests
	 */
	public function __construct(
		public array $resourceIds,
		public string $title,
		public ?string $description,
		public DateTimeImmutable $start,
		public DateTimeImmutable $end,
		public ?RecurrenceRule $recurrence,
		public array $participants,
		public array $invitees,
		public array $guests,
	) {
	}

	/**
	 * The same reservation without recurrence, for changing a single occurrence.
	 */
	public function withoutRecurrence(): self {
		return new self($this->resourceIds, $this->title, $this->description, $this->start, $this->end, null, $this->participants, $this->invitees, $this->guests);
	}

	/**
	 * Participants, invitees and guests (the owner is not counted).
	 */
	public function participantCount(): int {
		return count($this->participants) + count($this->invitees) + count($this->guests);
	}

	/**
	 * @param array<array-key, mixed> $data
	 * @throws ValidationException listing every invalid field
	 */
	public static function fromArray(array $data): self {
		$input = new InputReader($data);
		$resourceIds = array_values(array_unique($input->intList('resourceIds', 1, self::MAX_ID)));
		if ($resourceIds === [] && !$input->hasErrors()) {
			$input->error('resourceIds', InputReader::CODE_REQUIRED, 'At least one resource is required');
		}
		$title = $input->requiredString('title', self::MAX_TITLE_LENGTH);
		$description = $input->optionalString('description');
		$start = $input->requiredDateTime('start');
		$end = $input->requiredDateTime('end');
		if ($start !== null && $end !== null && $end <= $start) {
			$input->error('end', self::CODE_END_BEFORE_START, 'The end must be after the start');
		}

		$recurrence = null;
		$recurrenceData = $input->optionalObject('recurrence');
		if ($recurrenceData !== null) {
			try {
				$recurrence = RecurrenceRule::fromArray($recurrenceData);
			} catch (InvalidRecurrenceException $e) {
				$input->error('recurrence', self::CODE_INVALID_RECURRENCE, $e->getMessage());
			}
		}

		$participants = $input->stringList('participants', self::MAX_USER_ID_LENGTH);
		$invitees = $input->stringList('invitees', self::MAX_USER_ID_LENGTH);
		$people = [];
		foreach (['participants' => $participants, 'invitees' => $invitees] as $field => $userIds) {
			foreach ($userIds as $index => $userId) {
				if (isset($people[$userId])) {
					$input->error("{$field}.{$index}", self::CODE_DUPLICATE, "{$userId} is listed more than once");
				}
				$people[$userId] = true;
			}
		}

		$guests = [];
		foreach ($input->listOfObjects('guests') as $index => $item) {
			$guest = new InputReader($item, "guests.{$index}.");
			$email = $guest->requiredString('email', self::MAX_EMAIL_LENGTH);
			$name = $guest->optionalString('name', self::MAX_TITLE_LENGTH);
			if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
				$guest->error('email', self::CODE_INVALID_EMAIL, 'A valid email address is required');
			}
			$input->merge($guest);
			if (!$guest->hasErrors()) {
				$guests[] = new GuestInput(strtolower($email), $name);
			}
		}

		$input->throwIfInvalid();
		// Guaranteed by the checks above, which would have recorded errors otherwise.
		assert($resourceIds !== [] && $start !== null && $end !== null);
		return new self($resourceIds, $title, $description, $start, $end, $recurrence, $participants, $invitees, $guests);
	}
}
