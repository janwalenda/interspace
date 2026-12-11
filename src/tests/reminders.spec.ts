/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { BEFORE_END, leadTime, reminderOptions, reminderSummary } from '../reservation/reminders.ts'

describe('reminders', () => {
	it('writes lead times in the largest whole unit', () => {
		expect(leadTime(1)).toBe('1 minute')
		expect(leadTime(45)).toBe('45 minutes')
		expect(leadTime(60)).toBe('1 hour')
		expect(leadTime(90)).toBe('90 minutes')
		expect(leadTime(120)).toBe('2 hours')
		expect(leadTime(1440)).toBe('1 day')
		expect(leadTime(2880)).toBe('2 days')
		expect(leadTime(0)).toBe('0 minutes')
	})

	it('offers no reminder and the usual lead times', () => {
		expect(reminderOptions(BEFORE_END, null)).toEqual([
			{ id: null, label: 'No reminder' },
			{ id: 5, label: '5 minutes before' },
			{ id: 10, label: '10 minutes before' },
			{ id: 15, label: '15 minutes before' },
			{ id: 30, label: '30 minutes before' },
		])
		expect(reminderOptions(BEFORE_END, 15)).toHaveLength(5)
		expect(reminderOptions(BEFORE_END, 20).map((option) => option.id)).toEqual([null, 5, 10, 15, 20, 30])
	})

	it('summarises the reminders of a reservation', () => {
		expect(reminderSummary({ beforeStart: null, beforeEnd: null })).toBe('')
		expect(reminderSummary({ beforeStart: 60, beforeEnd: 10 })).toBe('1 hour before the start, 10 minutes before the end')
		expect(reminderSummary({ beforeStart: null, beforeEnd: 5 })).toBe('5 minutes before the end')
	})
})
