<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar\Scheduling;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\Interspace\Domain\Recurrence\RecurrenceRule;
use OCA\Interspace\Service\Input\ReservationInput;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\InvalidDataException;
use Sabre\VObject\Node;
use Sabre\VObject\Property;
use Sabre\VObject\Property\ICalendar\DateTime as DateTimeProperty;
use Sabre\VObject\Recur\EventIterator;
use Sabre\VObject\Recur\MaxInstancesExceededException;
use Sabre\VObject\Recur\NoInstancesException;

/**
 * Reads the event of an iTIP request into an Invitation in the schedule's time zone.
 *
 * Recurring events become a list of dates, so RRULE, RDATE and EXDATE are all supported, as long as
 * every occurrence starts at the same local time and lasts as long as the first one.
 */
final class InvitationParser {
	/**
	 * @param string $fallbackTitle title for events without SUMMARY
	 * @throws UnsupportedInvitationException
	 */
	public function parse(VCalendar $calendar, DateTimeZone $timeZone, string $fallbackTitle): Invitation {
		$master = $this->master($calendar);
		$start = $this->property($master, 'DTSTART');
		if (!$start instanceof DateTimeProperty || !$start->hasTime()) {
			throw new UnsupportedInvitationException(DeclineReason::ALL_DAY);
		}

		$occurrences = $this->occurrences($calendar, $master, $timeZone);
		$first = $occurrences[0];
		$duration = $first[1]->getTimestamp() - $first[0]->getTimestamp();
		$furtherDates = [];
		foreach (array_slice($occurrences, 1) as [$occurrenceStart, $occurrenceEnd]) {
			if ($occurrenceStart->format('H:i:s') !== $first[0]->format('H:i:s')
				|| $occurrenceEnd->getTimestamp() - $occurrenceStart->getTimestamp() !== $duration) {
				throw new UnsupportedInvitationException(DeclineReason::MOVED_OCCURRENCE);
			}
			$furtherDates[] = $occurrenceStart->format('Y-m-d');
		}

		$description = trim($this->text($master, 'DESCRIPTION'));
		return new Invitation(
			uid: $this->text($master, 'UID'),
			sequence: (int)$this->text($master, 'SEQUENCE'),
			title: $this->titleOf($calendar, $fallbackTitle),
			description: $description === '' ? null : $description,
			start: $first[0],
			end: $first[1],
			furtherDates: array_values(array_unique($furtherDates)),
		);
	}

	/**
	 * The title of the event, shortened to what Interspace stores.
	 *
	 * @param string $fallbackTitle title for events without SUMMARY
	 */
	public function titleOf(VCalendar $calendar, string $fallbackTitle): string {
		$event = $this->masterOrNull($calendar);
		$summary = $event === null ? '' : trim($this->text($event, 'SUMMARY'));
		return mb_substr($summary === '' ? $fallbackTitle : $summary, 0, ReservationInput::MAX_TITLE_LENGTH);
	}

	/**
	 * The UID of the event, or null if it has none.
	 */
	public function uidOf(VCalendar $calendar): ?string {
		$event = $this->masterOrNull($calendar);
		return $event === null ? null : $this->text($event, 'UID');
	}

	/**
	 * The main event, which carries the recurrence rule; overrides of single occurrences have a RECURRENCE-ID.
	 *
	 * @throws UnsupportedInvitationException
	 */
	private function master(VCalendar $calendar): VEvent {
		return $this->masterOrNull($calendar) ?? throw new UnsupportedInvitationException(DeclineReason::NO_EVENT);
	}

	private function masterOrNull(VCalendar $calendar): ?VEvent {
		/** @var list<Node> $events select() is untyped; the check below narrows each entry */
		$events = $calendar->select('VEVENT');
		foreach ($events as $event) {
			if ($event instanceof VEvent && $this->property($event, 'RECURRENCE-ID') === null && $this->text($event, 'UID') !== '') {
				return $event;
			}
		}
		return null;
	}

	private function property(VEvent $event, string $name): ?Property {
		/** @var list<Node> $properties */
		$properties = $event->select($name);
		$property = $properties[0] ?? null;
		return $property instanceof Property ? $property : null;
	}

	private function text(VEvent $event, string $name): string {
		return (string)$this->property($event, $name);
	}

	/**
	 * Start and end of every occurrence in the schedule's time zone.
	 *
	 * @return non-empty-list<array{DateTimeImmutable, DateTimeImmutable}>
	 * @throws UnsupportedInvitationException
	 */
	private function occurrences(VCalendar $calendar, VEvent $master, DateTimeZone $timeZone): array {
		try {
			$iterator = new EventIterator($calendar, $this->text($master, 'UID'), $timeZone);
		} catch (NoInstancesException|InvalidDataException) {
			throw new UnsupportedInvitationException(DeclineReason::NO_EVENT);
		}
		if ($iterator->isInfinite()) {
			throw new UnsupportedInvitationException(DeclineReason::ENDLESS);
		}
		$occurrences = [];
		try {
			while ($iterator->valid()) {
				if (count($occurrences) === RecurrenceRule::MAX_OCCURRENCES) {
					throw new UnsupportedInvitationException(DeclineReason::TOO_MANY);
				}
				$occurrences[] = [$this->local($iterator->getDtStart(), $timeZone), $this->local($iterator->getDtEnd(), $timeZone)];
				$iterator->next();
			}
		} catch (MaxInstancesExceededException) {
			throw new UnsupportedInvitationException(DeclineReason::TOO_MANY);
		}
		if ($occurrences === []) {
			throw new UnsupportedInvitationException(DeclineReason::NO_EVENT);
		}
		return $occurrences;
	}

	private function local(DateTimeInterface $time, DateTimeZone $timeZone): DateTimeImmutable {
		return DateTimeImmutable::createFromInterface($time)->setTimezone($timeZone);
	}
}
