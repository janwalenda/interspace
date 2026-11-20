<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Mail;

use OCA\Interspace\Calendar\Scheduling\DeclineReason;
use OCP\IL10N;

/**
 * Explains in the organizer's language why a room declined a Calendar app invitation.
 */
final class DeclineTexts {
	/**
	 * @param string $resource name of the room
	 */
	public function text(IL10N $l, DeclineReason $reason, string $resource): string {
		$count = (int)($reason->parameters['minutes'] ?? $reason->parameters['max'] ?? 0);
		return match ($reason->code) {
			DeclineReason::ALL_DAY => $l->t('All-day events cannot book rooms. Give the event a start and end time.'),
			DeclineReason::ENDLESS => $l->t('Recurring events need an end date or a number of occurrences.'),
			DeclineReason::TOO_MANY => $l->t('The event has too many occurrences.'),
			DeclineReason::MOVED_OCCURRENCE => $l->t('All occurrences must start at the same time and last equally long.'),
			DeclineReason::NO_EVENT, DeclineReason::INVALID => $l->t('The event could not be read.'),
			DeclineReason::UNKNOWN_ROOM => $l->t('The room does not exist anymore.'),
			'conflict' => $l->t('%s is already booked at this time.', [$resource]),
			'blackout' => $l->t('%1$s is not available: %2$s', [$resource, (string)($reason->parameters['title'] ?? '')]),
			'in_past' => $l->t('The event starts in the past.'),
			'multi_day_not_allowed' => $l->t('%s cannot be booked across several days.', [$resource]),
			'not_permitted' => $l->t('You may not book %s.', [$resource]),
			'resource_unavailable' => $l->t('%s cannot be booked at the moment.', [$resource]),
			'slot_not_bookable' => $l->t('%s cannot be booked during this time.', [$resource]),
			'not_aligned_to_slots' => $l->t('The event must start and end at the time slots of %s.', [$resource]),
			'too_many_participants' => $l->n('%1$s allows at most %2$s participant.', '%1$s allows at most %2$s participants.', $count, [$resource, $count]),
			'duration_too_short' => $l->n('%1$s must be booked for at least %2$s minute.', '%1$s must be booked for at least %2$s minutes.', $count, [$resource, $count]),
			'duration_too_long' => $l->n('%1$s can be booked for at most %2$s minute.', '%1$s can be booked for at most %2$s minutes.', $count, [$resource, $count]),
			'notice_too_short' => $l->n('%1$s must be booked at least %2$s minute in advance.', '%1$s must be booked at least %2$s minutes in advance.', $count, [$resource, $count]),
			'notice_too_long' => $l->n('%1$s can be booked at most %2$s minute in advance.', '%1$s can be booked at most %2$s minutes in advance.', $count, [$resource, $count]),
			default => $l->t('%s cannot be booked for this event.', [$resource]),
		};
	}
}
