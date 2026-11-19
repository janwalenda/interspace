<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Calendar;

use OCA\Interspace\Calendar\AppCalendarEvent;
use OCA\Interspace\Calendar\InterspaceVCalendar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCalendar;

#[CoversClass(AppCalendarEvent::class)]
#[CoversClass(InterspaceVCalendar::class)]
final class AppCalendarEventTest extends TestCase {
	public function testPropertiesAreReadableWithArraySyntax(): void {
		$event = (new InterspaceVCalendar())->add('VEVENT', ['UID' => 'abc@interspace', 'SUMMARY' => 'Sync']);

		self::assertInstanceOf(AppCalendarEvent::class, $event);
		self::assertTrue(isset($event['UID']));
		self::assertSame('abc@interspace', (string)$event['UID']);
		self::assertFalse(isset($event['LOCATION']));
		self::assertNull($event['LOCATION']);
		// Integer offsets keep addressing children, as in Sabre.
		self::assertTrue(isset($event[0]));
	}

	public function testEventsCanBeWrappedInPlainCalendars(): void {
		$event = (new InterspaceVCalendar())->add('VEVENT', ['UID' => 'abc@interspace', 'SUMMARY' => 'Sync']);

		$wrapped = new VCalendar([$event]);

		self::assertCount(1, $wrapped->select('VEVENT'));
		self::assertStringContainsString('SUMMARY:Sync', $wrapped->serialize());
	}
}
