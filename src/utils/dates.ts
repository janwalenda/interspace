/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getCanonicalLocale } from '@nextcloud/l10n'

const MS_PER_DAY = 86_400_000

/**
 * Add days to a local calendar date without time zone effects.
 *
 * @param date local date (YYYY-MM-DD)
 * @param days number of days to add, may be negative
 * @return the resulting local date (YYYY-MM-DD)
 */
export function addDays(date: string, days: number): string {
	return new Date(Date.parse(`${date}T00:00:00Z`) + days * MS_PER_DAY).toISOString().slice(0, 10)
}

/**
 * Today's date in a time zone.
 *
 * @param timeZone IANA time zone, e.g. Europe/Berlin
 * @param now the current instant, injectable for tests
 * @return local date (YYYY-MM-DD)
 */
export function today(timeZone: string, now: Date = new Date()): string {
	return new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now)
}

/**
 * The first day of the week that contains a date.
 *
 * @param date local date (YYYY-MM-DD)
 * @param weekStart first day of the week, ISO numbering (1 = Monday … 7 = Sunday)
 * @return local date (YYYY-MM-DD) of the week's first day
 */
export function startOfWeek(date: string, weekStart: number): string {
	const isoWeekday = ((new Date(`${date}T00:00:00Z`).getUTCDay() + 6) % 7) + 1
	return addDays(date, -((isoWeekday - weekStart + 7) % 7))
}

/**
 * Clock time of an instant in the user's locale, e.g. 09:00 or 9:00 AM.
 *
 * @param iso ISO 8601 instant
 * @param timeZone time zone to show the time in
 * @param locale BCP 47 locale, defaults to the Nextcloud user locale
 */
export function formatTime(iso: string, timeZone: string, locale: string = getCanonicalLocale()): string {
	return new Intl.DateTimeFormat(locale, { timeZone, hour: '2-digit', minute: '2-digit' }).format(new Date(iso))
}

/**
 * A local date written out, e.g. Monday, January 11, 2027.
 *
 * @param date local date (YYYY-MM-DD)
 * @param locale BCP 47 locale, defaults to the Nextcloud user locale
 */
export function formatDay(date: string, locale: string = getCanonicalLocale()): string {
	return new Intl.DateTimeFormat(locale, { timeZone: 'UTC', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(`${date}T00:00:00Z`))
}

/**
 * A time range in the user's locale, shortened where start and end share the date.
 *
 * @param start ISO 8601 start instant
 * @param end ISO 8601 end instant
 * @param timeZone time zone to show the range in
 * @param locale BCP 47 locale, defaults to the Nextcloud user locale
 */
export function formatDateTimeRange(start: string, end: string, timeZone: string, locale: string = getCanonicalLocale()): string {
	return new Intl.DateTimeFormat(locale, { timeZone, dateStyle: 'medium', timeStyle: 'short' }).formatRange(new Date(start), new Date(end))
}

/**
 * Wall-clock time of an instant in a time zone.
 *
 * @param iso ISO 8601 instant
 * @param timeZone IANA time zone
 * @return local date and time (YYYY-MM-DDTHH:mm)
 */
export function wallTime(iso: string, timeZone: string): string {
	const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {
		timeZone,
		year: 'numeric',
		month: '2-digit',
		day: '2-digit',
		hour: '2-digit',
		minute: '2-digit',
		hourCycle: 'h23',
	}).formatToParts(new Date(iso)).map((part) => [part.type, part.value]))
	return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`
}

/**
 * Offset of a time zone from UTC at an instant, in minutes.
 *
 * @param instant milliseconds since the epoch
 * @param timeZone IANA time zone
 */
function offsetMinutes(instant: number, timeZone: string): number {
	const local = wallTime(new Date(instant).toISOString(), timeZone)
	return Math.round((Date.parse(`${local}:00Z`) - Math.floor(instant / 60_000) * 60_000) / 60_000)
}

/**
 * An ISO 8601 timestamp with the time zone's offset for a wall-clock time.
 *
 * Times that a daylight saving change skips are moved forward by the gap.
 *
 * @param wall local date and time (YYYY-MM-DDTHH:mm)
 * @param timeZone IANA time zone
 * @return e.g. 2027-01-11T10:00:00+01:00
 */
export function zonedIso(wall: string, timeZone: string): string {
	const asUtc = Date.parse(`${wall}:00Z`)
	let offset = offsetMinutes(asUtc, timeZone)
	offset = offsetMinutes(asUtc - offset * 60_000, timeZone)
	const instant = asUtc - offset * 60_000
	const shifted = offsetMinutes(instant, timeZone)
	const local = new Date(instant + shifted * 60_000).toISOString().slice(0, 16)
	const sign = shifted < 0 ? '-' : '+'
	const absolute = Math.abs(shifted)
	const pad = (value: number): string => String(value).padStart(2, '0')
	return `${local}:00${sign}${pad(Math.floor(absolute / 60))}:${pad(absolute % 60)}`
}

/**
 * A Date whose local fields show a wall-clock time, for native date pickers.
 *
 * Pickers work in the browser's time zone, while bookings use the schedule's time zone;
 * the wall-clock time is carried over unchanged.
 *
 * @param wall local date and time (YYYY-MM-DDTHH:mm)
 */
export function wallToDate(wall: string): Date {
	const [date = '', time = ''] = wall.split('T')
	const [year = 0, month = 1, day = 1] = date.split('-').map(Number)
	const [hour = 0, minute = 0] = time.split(':').map(Number)
	return new Date(year, month - 1, day, hour, minute)
}

/**
 * The wall-clock time shown by a date picker's Date.
 *
 * @param date Date from a native date picker
 * @return local date and time (YYYY-MM-DDTHH:mm)
 */
export function dateToWall(date: Date): string {
	const pad = (value: number): string => String(value).padStart(2, '0')
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}
