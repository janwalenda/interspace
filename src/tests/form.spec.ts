/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { DEFAULT_COUNT, fieldErrors, formOf, isEmail, isoWeekday, newForm, toInput } from '../reservation/form.ts'
import { accessory, reservation } from './fixtures/data.ts'

const BERLIN = 'Europe/Berlin'

describe('reservation form', () => {
	it('starts a new booking from the selected slot in the schedule time zone', () => {
		const form = newForm(10, '2027-01-11T09:00:00+00:00', '2027-01-11T10:00:00+00:00', BERLIN)

		expect(form).toMatchObject({ resourceIds: [10], title: '', start: '2027-01-11T10:00', end: '2027-01-11T11:00' })
		// 2027-01-11 is a Monday, so weekly repetition preselects Monday.
		expect(form.repeat).toEqual({ type: 'none', interval: 1, weekdays: [1], end: 'count', count: DEFAULT_COUNT, until: '2027-02-08' })
	})

	it('turns the form into the API request', () => {
		const form = newForm(10, '2027-07-12T08:00:00Z', '2027-07-12T09:00:00Z', BERLIN)
		form.title = '  Planning '
		form.description = '   '
		form.repeat = { ...form.repeat, type: 'weekly', interval: 2, weekdays: [5, 1, 3] }
		form.guests = [{ email: 'guest@example.com', name: null }]

		expect(toInput(form, BERLIN)).toEqual({
			resourceIds: [10],
			title: 'Planning',
			description: null,
			start: '2027-07-12T10:00:00+02:00',
			end: '2027-07-12T11:00:00+02:00',
			recurrence: { type: 'weekly', interval: 2, weekdays: [1, 3, 5], count: DEFAULT_COUNT },
			participants: [],
			invitees: [],
			guests: [{ email: 'guest@example.com', name: null }],
			accessories: [],
			attributes: {},
			reminders: { beforeStart: null, beforeEnd: null },
		})

		form.repeat = { ...form.repeat, type: 'daily', end: 'until', until: '2027-07-31' }
		expect(toInput(form, BERLIN).recurrence).toEqual({ type: 'daily', interval: 2, until: '2027-07-31' })
	})

	it('reads existing reservations back, including their repetition', () => {
		const form = formOf(reservation({ recurrence: { type: 'weekly', interval: 1, weekdays: [1, 4], until: '2027-03-01' } }), BERLIN)

		expect(form).toMatchObject({ title: 'Board meeting', description: 'Quarterly numbers', start: '2027-01-11T10:00', participants: ['bob'], invitees: ['carol'] })
		expect(form.repeat).toMatchObject({ type: 'weekly', weekdays: [1, 4], end: 'until', until: '2027-03-01' })
		expect(toInput(form, BERLIN)).toMatchObject({ invitees: ['carol'], guests: [{ email: 'guest@example.com', name: 'Guest' }] })

		expect(formOf(reservation({ recurrence: { type: 'daily', count: 3 } }), BERLIN).repeat).toMatchObject({ type: 'daily', end: 'count', count: 3 })
		// Custom dates cannot be edited in the form and are left as a single booking.
		expect(formOf(reservation({ recurrence: { type: 'custom', dates: ['2027-01-12'] } }), BERLIN).repeat.type).toBe('none')
		expect(formOf(reservation({ description: null }), BERLIN).description).toBe('')
	})

	it('maps validation errors to their top-level field', () => {
		expect(fieldErrors({
			message: 'Invalid input',
			errors: [
				{ field: 'title', code: 'required', message: 'A title is required' },
				{ field: 'guests.0.email', code: 'invalid_email', message: 'A valid email address is required' },
				{ field: 'guests.1.email', code: 'invalid_email', message: 'Second message' },
			],
		})).toEqual({ title: 'This field is required', guests: 'Enter a valid email address' })
		expect(fieldErrors(null)).toEqual({})
	})

	it('knows weekdays and plausible email addresses', () => {
		expect(isoWeekday('2027-01-10')).toBe(7)
		expect(isoWeekday('2027-01-11')).toBe(1)
		expect(isEmail('guest@example.com')).toBe(true)
		expect(isEmail('guest@example')).toBe(false)
		expect(isEmail('no address')).toBe(false)
	})

	it('keeps the accessories of a reservation', () => {
		const form = formOf(reservation({ accessories: [{ id: 7, quantity: 2 }] }), BERLIN)

		expect(form.accessories).toEqual({ 7: 2 })
		expect(newForm(10, '2027-07-12T08:00:00Z', '2027-07-12T09:00:00Z', BERLIN).accessories).toEqual({})
		expect(toInput(form, BERLIN, [accessory()]).accessories).toEqual([{ id: 7, quantity: 2 }])
		// Without the catalog nothing is known to go with the resources.
		expect(toInput(form, BERLIN).accessories).toEqual([])
	})
})
