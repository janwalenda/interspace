/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { RuleViolation } from '../api/types.ts'

import { describe, expect, it } from 'vitest'
import { ApiError } from '../api/client.ts'
import { errorText, failureText, violationText } from '../api/messages.ts'
import { resource } from './fixtures/data.ts'

/**
 * @param overrides fields to change
 */
function violation(overrides: Partial<RuleViolation>): RuleViolation {
	return { code: 'conflict', message: 'English', resourceId: 10, start: null, parameters: {}, ...overrides }
}

describe('server messages', () => {
	it('explains field errors by their code', () => {
		expect(errorText({ field: 'title', code: 'required', message: 'A non-empty text is required' })).toBe('This field is required')
		expect(errorText({ field: 'slots', code: 'overlapping_slots', message: 'x' })).toBe('Time slots must not overlap')
		expect(errorText({ field: 'options.1', code: 'duplicate', message: 'x' })).toBe('This option is listed more than once')
		expect(errorText({ field: 'invitees.0', code: 'duplicate', message: 'x' })).toBe('This person is listed more than once')
		for (const [code, text] of [
			['pattern_mismatch', 'This value does not have the expected format'],
			['invalid_date', 'Enter a valid date'],
			['line_break', 'Enter a single line'],
			['options_required', 'Enter at least one option'],
			['immutable', 'This cannot be changed anymore'],
			['unknown_attribute', 'This entry does not exist anymore'],
		]) {
			expect(errorText({ field: 'attributes.1', code: code ?? '', message: 'x' })).toBe(text)
		}
		expect(errorText({ field: 'guests.0', code: 'unknown_principal', message: 'x' })).toBe('This user or group does not exist')
		expect(errorText({ field: 'x', code: 'something_new', message: 'Server text' })).toBe('Server text')
	})

	it.each([
		['invalid_length', 'This text is too long'],
		['invalid_type', 'This value is not valid'],
		['invalid', 'This value is not valid'],
		['out_of_range', 'This value is out of range'],
		['end_before_start', 'The end must be after the start'],
		['invalid_email', 'Enter a valid email address'],
		['invalid_recurrence', 'Check the repetition: it needs an end and an interval between 1 and 99'],
		['duplicate', 'This person is listed more than once'],
		['owner_as_participant', 'You take part anyway and do not need to add yourself'],
		['mixed_schedules', 'All resources must belong to the same schedule'],
		['min_greater_than_max', 'The maximum must not be smaller than the minimum'],
		['invalid_color', 'Choose a color like #0082c9'],
		['unknown_timezone', 'Unknown time zone'],
		['invalid_slot', 'A time slot must end after it starts'],
		['cycle', 'A group cannot be placed inside itself or one of its subgroups'],
		['unknown_user', 'This user or group does not exist'],
		['unknown_group', 'This user or group does not exist'],
		['unknown_resource', 'This entry does not exist anymore'],
		['unknown_parent', 'This entry does not exist anymore'],
		['unknown_reference', 'This entry does not exist anymore'],
		['unknown_scope', 'This entry does not exist anymore'],
	])('knows the field error %s', (code, text) => {
		expect(errorText({ field: 'x', code, message: 'English' })).toBe(text)
	})

	it('explains broken rules with the resource name, numbers and date', () => {
		const resources = [resource()]
		expect(violationText(violation({}), resources, 'Europe/Berlin')).toBe('Room A is already booked at this time')
		expect(violationText(violation({ code: 'duration_too_short', parameters: { minutes: 30 } }), resources, 'Europe/Berlin'))
			.toBe('Room A must be booked for at least 30 minutes')
		expect(violationText(violation({ code: 'too_many_participants', parameters: { max: 1 } }), resources, 'Europe/Berlin'))
			.toBe('Room A allows at most 1 participant')
		expect(violationText(violation({ code: 'not_permitted', resourceId: 99 }), resources, 'Europe/Berlin')).toBe('You may not book The resource')
		expect(violationText(violation({ code: 'something_new' }), resources, 'Europe/Berlin')).toBe('English')
		expect(violationText(violation({ code: 'blackout', parameters: { title: 'Maintenance' } }), resources, 'Europe/Berlin')).toBe('Room A is not available: Maintenance')
		expect(violationText(violation({ code: 'accessory_unavailable', resourceId: null, parameters: { accessory: 'Projector', quantity: 2 } }), resources, 'Europe/Berlin'))
			.toBe('Only 2 × Projector are available at this time')
		expect(violationText(violation({ code: 'accessory_unavailable', resourceId: null, parameters: { accessory: 'Projector', quantity: 1 } }), resources, 'Europe/Berlin'))
			.toBe('Only 1 × Projector is available at this time')
		expect(violationText(violation({ code: 'accessory_unavailable', resourceId: null, parameters: { accessory: 'Projector', quantity: 0 } }), resources, 'Europe/Berlin'))
			.toBe('Projector is fully booked at this time')
		expect(violationText(violation({ code: 'accessory_too_few', parameters: { accessory: 'Cable', quantity: 1 } }), resources, 'Europe/Berlin'))
			.toBe('Room A needs at least 1 × Cable')
		expect(violationText(violation({ code: 'accessory_too_many', parameters: { accessory: 'Cable', quantity: 3 } }), resources, 'Europe/Berlin'))
			.toBe('Room A allows at most 3 × Cable')
		expect(violationText(violation({ code: 'accessory_not_offered', resourceId: null, parameters: { accessory: 'Cable' } }), resources, 'Europe/Berlin'))
			.toBe('Cable cannot be booked with these resources')

		const dated = violationText(violation({ code: 'in_past', start: '2027-01-11T09:00:00+00:00' }), resources, 'Europe/Berlin')
		expect(dated).toMatch(/^The reservation starts in the past \(on .*2027.*10:00.*\)$/)
	})

	it.each([
		['conflict', 'Room A is already booked at this time'],
		['blackout', 'Room A is not available: '],
		['multi_day_not_allowed', 'Room A cannot be booked across several days'],
		['resource_unavailable', 'Room A cannot be booked at the moment'],
		['slot_not_bookable', 'Room A cannot be booked during this time'],
		['not_aligned_to_slots', 'The reservation must start and end at the time slots of Room A'],
		['duration_too_long', 'Room A can be booked for at most 0 minutes'],
		['notice_too_short', 'Room A must be booked at least 0 minutes in advance'],
		['notice_too_long', 'Room A can be booked at most 0 minutes in advance'],
	])('knows the rule %s', (code, text) => {
		expect(violationText(violation({ code }), [resource()], 'UTC')).toBe(text)
	})

	it.each([
		['hours', 'day', 1, 'You can book at most 1 hour per day'],
		['hours', 'week', 8, 'You can book at most 8 hours per week'],
		['hours', 'month', 20, 'You can book at most 20 hours per month'],
		['hours', 'year', 100, 'You can book at most 100 hours per year'],
		['reservations', 'day', 1, 'You can make at most 1 reservation per day'],
		['reservations', 'week', 3, 'You can make at most 3 reservations per week'],
		['reservations', 'month', 5, 'You can make at most 5 reservations per month'],
		['reservations', 'year', 9, 'You can make at most 9 reservations per year'],
	])('explains the quota of %s per %s', (unit, period, amount, text) => {
		expect(violationText(violation({ code: 'quota_exceeded', parameters: { quotaId: 1, amount, unit, period } }), [resource()], 'UTC')).toBe(text)
	})

	it('explains failed requests', () => {
		expect(failureText(new ApiError('Forbidden', 403, null), 'Fallback')).toBe('You are not allowed to do this')
		expect(failureText(new ApiError('Gone', 404, null), 'Fallback')).toBe('This entry does not exist anymore')
		expect(failureText(new ApiError('Invalid', 400, { message: 'Invalid', errors: [{ field: 'end', code: 'end_before_start', message: 'x' }] }), 'Fallback'))
			.toBe('The end must be after the start')
		expect(failureText(new ApiError('Conflict', 409, { message: 'Conflict' }), 'Fallback')).toBe('Fallback')
		expect(failureText(new Error('offline'), 'Fallback')).toBe('Fallback')
	})
})
