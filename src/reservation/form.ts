/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Accessory, ApiErrorBody, Attribute, AttributeValues, Guest, RecurrenceInput, RecurrenceType, Reminders, Reservation, ReservationInput } from '../api/types.ts'

import { errorText } from '../api/messages.ts'
import { attributeInput } from '../attributes.ts'
import { addDays, wallTime, zonedIso } from '../utils/dates.ts'
import { bookedAccessories } from './accessories.ts'

export type RepeatType = 'none' | Exclude<RecurrenceType, 'custom'>
export type RepeatEnd = 'count' | 'until'

/** Default number of occurrences when a booking starts to repeat. */
export const DEFAULT_COUNT = 5
const DAYS_UNTIL_DEFAULT_END = 28

export interface RepeatForm {
	type: RepeatType
	interval: number
	/** ISO weekdays (1 = Monday … 7 = Sunday), used by weekly repetition */
	weekdays: number[]
	end: RepeatEnd
	count: number
	/** last day (YYYY-MM-DD) */
	until: string
}

/**
 * The editable state of the reservation dialog. Times are wall-clock times in the schedule's time zone.
 */
export interface ReservationForm {
	resourceIds: number[]
	title: string
	description: string
	/** YYYY-MM-DDTHH:mm */
	start: string
	/** YYYY-MM-DDTHH:mm */
	end: string
	repeat: RepeatForm
	participants: string[]
	invitees: string[]
	guests: Guest[]
	/** quantities keyed by accessory ID */
	accessories: Record<number, number>
	attributes: AttributeValues
	reminders: Reminders
}

/**
 * ISO weekday (1 = Monday … 7 = Sunday) of a local date.
 *
 * @param date local date (YYYY-MM-DD)
 */
export function isoWeekday(date: string): number {
	return ((new Date(`${date}T00:00:00Z`).getUTCDay() + 6) % 7) + 1
}

/**
 * Repetition defaults that fit a start time.
 *
 * @param start wall-clock start (YYYY-MM-DDTHH:mm)
 */
function defaultRepeat(start: string): RepeatForm {
	const day = start.slice(0, 10)
	return { type: 'none', interval: 1, weekdays: [isoWeekday(day)], end: 'count', count: DEFAULT_COUNT, until: addDays(day, DAYS_UNTIL_DEFAULT_END) }
}

/**
 * A new reservation for a free slot.
 *
 * @param resourceId the resource of the selected slot
 * @param start start of the slot (ISO 8601)
 * @param end end of the slot (ISO 8601)
 * @param timeZone the schedule's time zone
 */
export function newForm(resourceId: number, start: string, end: string, timeZone: string): ReservationForm {
	const wallStart = wallTime(start, timeZone)
	return {
		resourceIds: [resourceId],
		title: '',
		description: '',
		start: wallStart,
		end: wallTime(end, timeZone),
		repeat: defaultRepeat(wallStart),
		participants: [],
		invitees: [],
		guests: [],
		accessories: {},
		attributes: {},
		reminders: { beforeStart: null, beforeEnd: null },
	}
}

/**
 * The form for changing an existing reservation.
 *
 * @param reservation the reservation as returned by the API
 * @param timeZone the schedule's time zone
 */
export function formOf(reservation: Reservation, timeZone: string): ReservationForm {
	const start = wallTime(reservation.start, timeZone)
	return {
		resourceIds: [...reservation.resourceIds],
		title: reservation.title,
		description: reservation.description ?? '',
		start,
		end: wallTime(reservation.end, timeZone),
		repeat: repeatOf(reservation.recurrence, start),
		participants: [...reservation.participants],
		invitees: [...reservation.invitees],
		guests: reservation.guests.map((guest) => ({ ...guest })),
		accessories: Object.fromEntries(reservation.accessories.map((booked) => [booked.id, booked.quantity])),
		attributes: { ...reservation.attributes },
		reminders: { ...reservation.reminders },
	}
}

/**
 * Read a stored recurrence rule back into the form. Custom dates are not editable here.
 *
 * @param recurrence the rule as returned by the API
 * @param start wall-clock start of the occurrence
 */
export function repeatOf(recurrence: Record<string, unknown> | null, start: string): RepeatForm {
	const repeat = defaultRepeat(start)
	const type = recurrence?.type
	if (typeof type !== 'string' || !isRepeatType(type) || type === 'none') {
		return repeat
	}
	repeat.type = type
	if (typeof recurrence?.interval === 'number') {
		repeat.interval = recurrence.interval
	}
	if (Array.isArray(recurrence?.weekdays)) {
		repeat.weekdays = recurrence.weekdays.filter((day): day is number => typeof day === 'number')
	}
	if (typeof recurrence?.until === 'string') {
		repeat.end = 'until'
		repeat.until = recurrence.until
	} else if (typeof recurrence?.count === 'number') {
		repeat.count = recurrence.count
	}
	return repeat
}

/**
 * @param value a recurrence type from the API
 */
function isRepeatType(value: string): value is RepeatType {
	return ['none', 'daily', 'weekly', 'monthly_by_day', 'monthly_by_weekday', 'yearly'].includes(value)
}

/**
 * The recurrence rule of a form, or null for a single booking.
 *
 * @param repeat the repetition part of the form
 */
export function recurrenceOf(repeat: RepeatForm): RecurrenceInput | null {
	if (repeat.type === 'none') {
		return null
	}
	const rule: RecurrenceInput = { type: repeat.type, interval: repeat.interval }
	if (repeat.type === 'weekly') {
		rule.weekdays = [...repeat.weekdays].sort((a, b) => a - b)
	}
	if (repeat.end === 'until') {
		rule.until = repeat.until
	} else {
		rule.count = repeat.count
	}
	return rule
}

/**
 * The API request body of a form.
 *
 * Accessories that do not go with the selected resources are left out.
 *
 * @param form the dialog's state
 * @param timeZone the schedule's time zone
 * @param accessories all accessories
 * @param attributes the reservation attributes shown in the form
 */
export function toInput(form: ReservationForm, timeZone: string, accessories: Accessory[] = [], attributes: Attribute[] = []): ReservationInput {
	const description = form.description.trim()
	return {
		resourceIds: [...form.resourceIds],
		title: form.title.trim(),
		description: description === '' ? null : description,
		start: zonedIso(form.start, timeZone),
		end: zonedIso(form.end, timeZone),
		recurrence: recurrenceOf(form.repeat),
		participants: [...form.participants],
		invitees: [...form.invitees],
		guests: form.guests.map((guest) => ({ ...guest })),
		accessories: bookedAccessories(form.accessories, accessories, form.resourceIds),
		attributes: attributeInput(form.attributes, attributes),
		reminders: { ...form.reminders },
	}
}

/**
 * The first error message per form field, in the user's language, from a validation error response.
 *
 * Nested API fields such as guests.0.email are reported on their top-level field.
 *
 * @param body the error body of a failed request
 */
export function fieldErrors(body: ApiErrorBody | null): Record<string, string> {
	const errors: Record<string, string> = {}
	for (const error of body?.errors ?? []) {
		const field = error.field.split('.')[0] ?? error.field
		errors[field] ??= errorText(error)
	}
	return errors
}

/**
 * Whether a guest email address is plausible enough to add; the server validates it again.
 *
 * @param email the entered address
 */
export function isEmail(email: string): boolean {
	return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)
}
