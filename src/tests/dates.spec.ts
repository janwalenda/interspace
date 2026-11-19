/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { addDays, formatDateTimeRange, formatDay, formatTime, startOfWeek, today } from '../utils/dates.ts'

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
