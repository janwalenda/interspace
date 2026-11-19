<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar;

use Sabre\VObject\Component\Available;
use Sabre\VObject\Component\VAlarm;
use Sabre\VObject\Component\VAvailability;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VFreeBusy;
use Sabre\VObject\Component\VJournal;
use Sabre\VObject\Component\VTimeZone;
use Sabre\VObject\Component\VTodo;

/**
 * VCALENDAR that creates its VEVENTs as AppCalendarEvent; all other components as in Sabre.
 */
final class InterspaceVCalendar extends VCalendar {
	public static $componentMap = [
		'VCALENDAR' => self::class,
		'VALARM' => VAlarm::class,
		'VEVENT' => AppCalendarEvent::class,
		'VFREEBUSY' => VFreeBusy::class,
		'VAVAILABILITY' => VAvailability::class,
		'AVAILABLE' => Available::class,
		'VJOURNAL' => VJournal::class,
		'VTIMEZONE' => VTimeZone::class,
		'VTODO' => VTodo::class,
	];
}
