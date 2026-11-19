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
