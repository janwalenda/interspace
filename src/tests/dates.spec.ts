/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { addDays, dateToWall, formatDateTimeRange, formatDay, formatTime, startOfWeek, today, wallTime, wallToDate, zonedIso } from '../utils/dates.ts'

describe('date helpers', () => {
	it('adds days across months and years', () => {
		expect(addDays('2026-12-31', 1)).toBe('2027-01-01')
		expect(addDays('2027-03-01', -1)).toBe('2027-02-28')
		expect(addDays('2026-10-25', 1)).toBe('2026-10-26')
	})

	it('finds the start of the week for any week start', () => {
		// 2027-01-13 is a Wednesday.
		expect(startOfWeek('2027-01-13', 1)).toBe('2027-01-11')
		expect(startOfWeek('2027-01-13', 7)).toBe('2027-01-10')
		expect(startOfWeek('2027-01-11', 1)).toBe('2027-01-11')
	})

	it('uses the time zone for today', () => {
		const lateEvening = new Date('2027-01-11T23:30:00Z')

		expect(today('UTC', lateEvening)).toBe('2027-01-11')
		expect(today('Europe/Berlin', lateEvening)).toBe('2027-01-12')
	})

	it('formats times and days in the given locale and time zone', () => {
		expect(formatTime('2027-01-11T09:00:00Z', 'Europe/Berlin', 'de-DE')).toBe('10:00')
		expect(formatTime('2027-01-11T09:00:00Z', 'Europe/Berlin', 'en-US')).toBe('10:00 AM')
		expect(formatDay('2027-01-11', 'en-US')).toBe('Monday, January 11, 2027')
		expect(formatDateTimeRange('2027-01-11T09:00:00Z', '2027-01-11T10:00:00Z', 'Europe/Berlin', 'en-US')).toContain('10:00')
	})
})

describe('schedule wall-clock times', () => {
	it('reads the wall-clock time of an instant in a time zone', () => {
		expect(wallTime('2027-01-11T09:00:00+00:00', 'Europe/Berlin')).toBe('2027-01-11T10:00')
		expect(wallTime('2027-07-11T23:30:00Z', 'Europe/Berlin')).toBe('2027-07-12T01:30')
		expect(wallTime('2027-01-11T00:15:00Z', 'America/New_York')).toBe('2027-01-10T19:15')
	})

	it('writes wall-clock times with the offset that applies at that time', () => {
		expect(zonedIso('2027-01-11T10:00', 'Europe/Berlin')).toBe('2027-01-11T10:00:00+01:00')
		expect(zonedIso('2027-07-11T10:00', 'Europe/Berlin')).toBe('2027-07-11T10:00:00+02:00')
		expect(zonedIso('2027-01-11T19:15', 'America/New_York')).toBe('2027-01-11T19:15:00-05:00')
		expect(zonedIso('2027-01-11T10:00', 'Asia/Kolkata')).toBe('2027-01-11T10:00:00+05:30')
		expect(zonedIso('2027-01-11T10:00', 'UTC')).toBe('2027-01-11T10:00:00+00:00')
	})

	it('handles daylight saving changes', () => {
		// 02:30 does not exist on 28 March 2027 in Berlin; it is moved forward by the gap.
		expect(zonedIso('2027-03-28T02:30', 'Europe/Berlin')).toBe('2027-03-28T03:30:00+02:00')
		expect(zonedIso('2027-03-28T03:00', 'Europe/Berlin')).toBe('2027-03-28T03:00:00+02:00')
		expect(zonedIso('2027-03-28T01:59', 'Europe/Berlin')).toBe('2027-03-28T01:59:00+01:00')
		expect(wallTime(zonedIso('2027-10-31T04:00', 'Europe/Berlin'), 'Europe/Berlin')).toBe('2027-10-31T04:00')
	})

	it('carries wall-clock times over to date pickers unchanged', () => {
		const date = wallToDate('2027-01-11T10:30')
		expect([date.getFullYear(), date.getMonth(), date.getDate(), date.getHours(), date.getMinutes()]).toEqual([2027, 0, 11, 10, 30])
		expect(dateToWall(date)).toBe('2027-01-11T10:30')
		expect(dateToWall(new Date(2027, 11, 31, 0, 5))).toBe('2027-12-31T00:05')
	})
})
