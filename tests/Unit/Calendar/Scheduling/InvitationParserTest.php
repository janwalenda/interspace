<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Calendar\Scheduling;

use DateTimeZone;
use OCA\Interspace\Calendar\Scheduling\DeclineReason;
use OCA\Interspace\Calendar\Scheduling\Invitation;
use OCA\Interspace\Calendar\Scheduling\InvitationParser;
use OCA\Interspace\Calendar\Scheduling\UnsupportedInvitationException;
use OCA\Interspace\Domain\Recurrence\RecurrenceRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Reader;

#[CoversClass(InvitationParser::class)]
#[CoversClass(Invitation::class)]
#[CoversClass(UnsupportedInvitationException::class)]
final class InvitationParserTest extends TestCase {
	private const FALLBACK = 'Calendar booking';

	private InvitationParser $parser;
	private DateTimeZone $berlin;

	#[\Override]
	protected function setUp(): void {
		$this->parser = new InvitationParser();
		$this->berlin = new DateTimeZone('Europe/Berlin');
	}

	public function testSingleEventInTheScheduleTimeZone(): void {
		$invitation = $this->parser->parse($this->calendar(<<<'ICS'
			UID:single
			SEQUENCE:3
			DTSTART:20270111T090000Z
			DTEND:20270111T100000Z
			SUMMARY:  Planning
			DESCRIPTION:Agenda
			ICS), $this->berlin, self::FALLBACK);

		self::assertSame('single', $invitation->uid);
		self::assertSame(3, $invitation->sequence);
		self::assertSame('Planning', $invitation->title);
		self::assertSame('Agenda', $invitation->description);
		self::assertSame('2027-01-11T10:00:00+01:00', $invitation->start->format(DATE_ATOM));
		self::assertSame('2027-01-11T11:00:00+01:00', $invitation->end->format(DATE_ATOM));
		self::assertSame([], $invitation->furtherDates);
		self::assertSame([
			'resourceIds' => [7],
			'title' => 'Planning',
			'description' => 'Agenda',
			'start' => '2027-01-11T10:00:00+01:00',
			'end' => '2027-01-11T11:00:00+01:00',
		], $invitation->reservationInput(7));
	}

	public function testFloatingTimesAreReadAsScheduleTimeAndMissingTitlesFallBack(): void {
		$calendar = $this->calendar(<<<'ICS'
			UID:floating
			DTSTART:20270111T090000
			DURATION:PT90M
			ICS);
		$invitation = $this->parser->parse($calendar, $this->berlin, self::FALLBACK);

		self::assertSame('2027-01-11T09:00:00+01:00', $invitation->start->format(DATE_ATOM));
		self::assertSame('2027-01-11T10:30:00+01:00', $invitation->end->format(DATE_ATOM));
		self::assertSame(self::FALLBACK, $invitation->title);
		self::assertNull($invitation->description);
		self::assertSame(self::FALLBACK, $this->parser->titleOf($calendar, self::FALLBACK));
		self::assertSame('floating', $this->parser->uidOf($calendar));
	}

	public function testLongTitlesAreShortened(): void {
		$invitation = $this->parser->parse($this->calendar("UID:long\nDTSTART:20270111T090000Z\nDTEND:20270111T100000Z\nSUMMARY:" . str_repeat('x', 300)), $this->berlin, self::FALLBACK);

		self::assertSame(255, mb_strlen($invitation->title));
	}

	public function testRecurrenceBecomesDatesIncludingExceptionsAndDaylightSaving(): void {
		// Weekly at 10:00 Berlin time across the change to summer time on 28 March 2027, one week skipped.
		$invitation = $this->parser->parse($this->calendar(<<<'ICS'
			UID:weekly
			DTSTART;TZID=Europe/Berlin:20270322T100000
			DTEND;TZID=Europe/Berlin:20270322T110000
			RRULE:FREQ=WEEKLY;COUNT=4
			EXDATE;TZID=Europe/Berlin:20270405T100000
			ICS, withTimeZone: true), $this->berlin, self::FALLBACK);

		self::assertSame('2027-03-22T10:00:00+01:00', $invitation->start->format(DATE_ATOM));
		self::assertSame(['2027-03-29', '2027-04-12'], $invitation->furtherDates);
		self::assertSame(['type' => 'custom', 'dates' => ['2027-03-29', '2027-04-12']], $invitation->reservationInput(1)['recurrence'] ?? null);
	}

	public function testOverridesThatKeepTheTimeAreAccepted(): void {
		$invitation = $this->parser->parse($this->calendar(<<<'ICS'
			UID:override
			DTSTART:20270111T090000Z
			DTEND:20270111T100000Z
			RRULE:FREQ=DAILY;COUNT=2
			SUMMARY:Daily
			END:VEVENT
			BEGIN:VEVENT
			UID:override
			RECURRENCE-ID:20270112T090000Z
			DTSTART:20270112T090000Z
			DTEND:20270112T100000Z
			SUMMARY:Daily (renamed)
			ICS), $this->berlin, self::FALLBACK);

		self::assertSame('Daily', $invitation->title);
		self::assertSame(['2027-01-12'], $invitation->furtherDates);
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function unsupportedProvider(): iterable {
		yield 'all-day' => ["UID:a\nDTSTART;VALUE=DATE:20270111\nDTEND;VALUE=DATE:20270112", DeclineReason::ALL_DAY];
		yield 'endless' => ["UID:e\nDTSTART:20270111T090000Z\nDTEND:20270111T100000Z\nRRULE:FREQ=DAILY", DeclineReason::ENDLESS];
		yield 'too many' => ["UID:t\nDTSTART:20270111T090000Z\nDTEND:20270111T100000Z\nRRULE:FREQ=DAILY;COUNT=" . (RecurrenceRule::MAX_OCCURRENCES + 1), DeclineReason::TOO_MANY];
		yield 'moved occurrence' => [
			"UID:m\nDTSTART:20270111T090000Z\nDTEND:20270111T100000Z\nRRULE:FREQ=DAILY;COUNT=2\nEND:VEVENT\nBEGIN:VEVENT\nUID:m\nRECURRENCE-ID:20270112T090000Z\nDTSTART:20270112T110000Z\nDTEND:20270112T120000Z",
			DeclineReason::MOVED_OCCURRENCE,
		];
		yield 'longer occurrence' => [
			"UID:l\nDTSTART:20270111T090000Z\nDTEND:20270111T100000Z\nRRULE:FREQ=DAILY;COUNT=2\nEND:VEVENT\nBEGIN:VEVENT\nUID:l\nRECURRENCE-ID:20270112T090000Z\nDTSTART:20270112T090000Z\nDTEND:20270112T110000Z",
			DeclineReason::MOVED_OCCURRENCE,
		];
		yield 'only an override' => ["UID:o\nRECURRENCE-ID:20270112T090000Z\nDTSTART:20270112T090000Z\nDTEND:20270112T100000Z", DeclineReason::NO_EVENT];
		yield 'everything excluded' => ["UID:x\nDTSTART:20270111T090000Z\nDTEND:20270111T100000Z\nRRULE:FREQ=DAILY;COUNT=1\nEXDATE:20270111T090000Z", DeclineReason::NO_EVENT];
	}

	#[DataProvider('unsupportedProvider')]
	public function testUnsupportedEventsAreDeclinedWithAReason(string $event, string $reason): void {
		try {
			$this->parser->parse($this->calendar($event), $this->berlin, self::FALLBACK);
			self::fail('Expected an unsupported invitation');
		} catch (UnsupportedInvitationException $e) {
			self::assertSame($reason, $e->reason);
		}
	}

	public function testCalendarsWithoutEventHaveNoUidAndUseTheFallbackTitle(): void {
		$calendar = new VCalendar();

		self::assertNull($this->parser->uidOf($calendar));
		self::assertSame(self::FALLBACK, $this->parser->titleOf($calendar, self::FALLBACK));
	}

	private function calendar(string $event, bool $withTimeZone = false): VCalendar {
		$timeZone = $withTimeZone ? <<<'ICS'
			BEGIN:VTIMEZONE
			TZID:Europe/Berlin
			BEGIN:STANDARD
			DTSTART:19701025T030000
			RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU
			TZOFFSETFROM:+0200
			TZOFFSETTO:+0100
			END:STANDARD
			BEGIN:DAYLIGHT
			DTSTART:19700329T020000
			RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU
			TZOFFSETFROM:+0100
			TZOFFSETTO:+0200
			END:DAYLIGHT
			END:VTIMEZONE

			ICS : '';
		$calendar = Reader::read("BEGIN:VCALENDAR\nVERSION:2.0\nPRODID:-//Test//EN\nMETHOD:REQUEST\n{$timeZone}BEGIN:VEVENT\nDTSTAMP:20261120T120000Z\n{$event}\nEND:VEVENT\nEND:VCALENDAR\n");
		self::assertInstanceOf(VCalendar::class, $calendar);
		return $calendar;
	}
}
