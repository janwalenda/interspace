<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar\Scheduling;

use DateTimeImmutable;
use OCA\Interspace\Domain\Validation\RuleViolation;

/**
 * Why Interspace declined a room invitation from the Calendar app. `code` is either a rule violation
 * code or one of the constants below; the mail translates it.
 */
final readonly class DeclineReason {
	public const ALL_DAY = 'all_day';
	public const ENDLESS = 'endless_recurrence';
	public const TOO_MANY = 'too_many_occurrences';
	public const MOVED_OCCURRENCE = 'moved_occurrence';
	public const NO_EVENT = 'no_event';
	public const UNKNOWN_ORGANIZER = 'unknown_organizer';
	public const UNKNOWN_ROOM = 'unknown_room';
	public const INVALID = 'invalid_event';

	/**
	 * @param array<string, int|string> $parameters values for the message, e.g. minutes
	 * @param DateTimeImmutable|null $occurrenceStart the affected occurrence of a recurring event
	 */
	public function __construct(
		public string $code,
		public array $parameters = [],
		public ?DateTimeImmutable $occurrenceStart = null,
	) {
	}

	public static function fromViolation(RuleViolation $violation): self {
		return new self($violation->code, $violation->parameters, $violation->occurrenceStart);
	}
}
