/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { cleanResource, generateSlots, minutesToTime, newResource, newSchedule, resourceInputOf, scheduleInputOf, sortSlots } from '../admin/forms.ts'
import { resource } from './fixtures/data.ts'

describe('administration forms', () => {
	it('writes minutes as clock times', () => {
		expect(minutesToTime(0)).toBe('00:00')
		expect(minutesToTime(510)).toBe('08:30')
		expect(minutesToTime(1440)).toBe('24:00')
	})

	it('generates evenly sized slots and drops a shorter remainder', () => {
		expect(generateSlots(480, 600, 45)).toEqual([
			{ weekday: null, startMinute: 480, endMinute: 525, bookable: true, label: null },
			{ weekday: null, startMinute: 525, endMinute: 570, bookable: true, label: null },
		])
		expect(generateSlots(480, 600, 0)).toEqual([])
		expect(generateSlots(600, 480, 60)).toEqual([])
	})

	it('orders slots by weekday and start', () => {
		const slot = (weekday: number | null, startMinute: number) => ({ weekday, startMinute, endMinute: startMinute + 60, bookable: true, label: null })
		expect(sortSlots([slot(2, 480), slot(null, 600), slot(1, 540), slot(null, 480)]).map((s) => [s.weekday, s.startMinute]))
			.toEqual([[null, 480], [null, 600], [1, 540], [2, 480]])
	})

	it('starts schedules with office hours and copies existing ones', () => {
		const schedule = newSchedule('Europe/Berlin')
		expect(schedule).toMatchObject({ areaId: null, name: '', timezone: 'Europe/Berlin', weekStart: 1, daysVisible: 7 })
		expect(newSchedule('UTC', 4).areaId).toBe(4)
		expect(schedule.slots).toHaveLength(10)
		expect(schedule.slots[0]).toMatchObject({ startMinute: 480, endMinute: 540 })

		const details = { id: 3, areaId: 2, name: 'Office', description: null, timezone: 'UTC', weekStart: 7, daysVisible: 5, slots: schedule.slots }
		const copy = scheduleInputOf(details)
		expect(copy).toEqual({ areaId: 2, name: 'Office', description: null, timezone: 'UTC', weekStart: 7, daysVisible: 5, slots: schedule.slots })
		expect(copy.slots[0]).not.toBe(schedule.slots[0])
	})

	it('drops viewer specific fields and cleans entered values', () => {
		const input = resourceInputOf(resource({ isAdmin: true, access: 'book', status: 'unavailable', statusReason: 'Repair' }))
		expect(input).not.toHaveProperty('id')
		expect(input).not.toHaveProperty('access')
		expect(input).not.toHaveProperty('isAdmin')

		const entered = { ...newResource(1), name: ' Room ', location: ' ', description: ' Big ', minDuration: '30' as unknown as number, maxDuration: '' as unknown as number, statusReason: 'Ignored' }
		expect(cleanResource(entered)).toMatchObject({ name: 'Room', location: null, description: 'Big', minDuration: 30, maxDuration: null, statusReason: null })
		expect(cleanResource({ ...input, statusReason: ' Repair ' }).statusReason).toBe('Repair')
	})

	it('only keeps an automatic release for resources that require check-in', () => {
		const entered = { ...newResource(1), name: 'Room', requiresCheckIn: true, autoReleaseAfter: '10' as unknown as number }
		expect(cleanResource(entered).autoReleaseAfter).toBe(10)
		expect(cleanResource({ ...entered, autoReleaseAfter: '' as unknown as number }).autoReleaseAfter).toBeNull()
		expect(cleanResource({ ...entered, requiresCheckIn: false }).autoReleaseAfter).toBeNull()
	})
})
