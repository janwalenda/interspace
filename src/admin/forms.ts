/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Resource, ResourceInput, ScheduleDetails, ScheduleInput, Slot } from '../api/types.ts'

export const MINUTES_PER_DAY = 1440
const MINUTES_PER_HOUR = 60
const DEFAULT_DAY_START = 8 * MINUTES_PER_HOUR
const DEFAULT_DAY_END = 18 * MINUTES_PER_HOUR
const DEFAULT_SLOT_LENGTH = MINUTES_PER_HOUR
export const DEFAULT_DAYS_VISIBLE = 7

/**
 * Clock time of minutes after midnight, e.g. 510 → 08:30 and 1440 → 24:00.
 *
 * @param minutes minutes after local midnight
 */
export function minutesToTime(minutes: number): string {
	const pad = (value: number): string => String(value).padStart(2, '0')
	return `${pad(Math.floor(minutes / MINUTES_PER_HOUR))}:${pad(minutes % MINUTES_PER_HOUR)}`
}

/**
 * Bookable slots of equal length between two times on every day.
 *
 * A remainder that is shorter than a slot is left out.
 *
 * @param from start of the first slot, minutes after midnight
 * @param to end of the last slot, minutes after midnight
 * @param length length of a slot in minutes
 */
export function generateSlots(from: number, to: number, length: number): Slot[] {
	const slots: Slot[] = []
	if (length <= 0) {
		return slots
	}
	for (let start = from; start + length <= to; start += length) {
		slots.push({ weekday: null, startMinute: start, endMinute: start + length, bookable: true, label: null })
	}
	return slots
}

/**
 * Slots ordered by weekday (every day first) and start time.
 *
 * @param slots slots in any order
 */
export function sortSlots(slots: Slot[]): Slot[] {
	return [...slots].sort((a, b) => (a.weekday ?? 0) - (b.weekday ?? 0) || a.startMinute - b.startMinute)
}

/**
 * A new schedule with hourly slots during office hours.
 *
 * @param timezone time zone of the administrator
 * @param areaId area of the new schedule, null for none
 */
export function newSchedule(timezone: string, areaId: number | null = null): ScheduleInput {
	return {
		areaId,
		name: '',
		description: null,
		timezone,
		weekStart: 1,
		daysVisible: DEFAULT_DAYS_VISIBLE,
		slots: generateSlots(DEFAULT_DAY_START, DEFAULT_DAY_END, DEFAULT_SLOT_LENGTH),
	}
}

/**
 * The editable copy of an existing schedule.
 *
 * @param schedule the schedule with its slot layout
 */
export function scheduleInputOf(schedule: ScheduleDetails): ScheduleInput {
	return {
		areaId: schedule.areaId,
		name: schedule.name,
		description: schedule.description,
		timezone: schedule.timezone,
		weekStart: schedule.weekStart,
		daysVisible: schedule.daysVisible,
		slots: schedule.slots.map((slot) => ({ ...slot })),
	}
}

/**
 * A new, freely bookable resource.
 *
 * @param scheduleId schedule the resource belongs to
 */
export function newResource(scheduleId: number): ResourceInput {
	return {
		scheduleId,
		typeId: null,
		groupId: null,
		name: '',
		description: null,
		location: null,
		status: 'available',
		statusReason: null,
		minDuration: null,
		maxDuration: null,
		minNotice: null,
		maxNotice: null,
		bufferTime: null,
		maxParticipants: null,
		allowMultiDay: false,
		requiresApproval: false,
		requiresCheckIn: false,
		autoReleaseAfter: null,
		color: null,
		sortOrder: null,
		attributes: {},
	}
}

/**
 * The editable copy of an existing resource, without the fields that depend on the viewer.
 *
 * @param resource the resource as returned by the API
 */
export function resourceInputOf(resource: Resource): ResourceInput {
	const { id, access, isAdmin, ...input } = resource
	void [id, access, isAdmin]
	return { ...input, attributes: { ...input.attributes } }
}

/**
 * Empty texts become null, so optional fields are cleared instead of stored empty.
 *
 * @param input the edited resource
 */
export function cleanResource(input: ResourceInput): ResourceInput {
	const text = (value: string | null): string | null => (value === null || value.trim() === '' ? null : value.trim())
	const number = (value: number | string | null): number | null => (value === null || value === '' ? null : Number(value))
	return {
		...input,
		name: input.name.trim(),
		description: text(input.description),
		location: text(input.location),
		statusReason: input.status === 'available' ? null : text(input.statusReason),
		minDuration: number(input.minDuration),
		maxDuration: number(input.maxDuration),
		minNotice: number(input.minNotice),
		maxNotice: number(input.maxNotice),
		bufferTime: number(input.bufferTime),
		maxParticipants: number(input.maxParticipants),
		sortOrder: number(input.sortOrder),
		autoReleaseAfter: input.requiresCheckIn ? number(input.autoReleaseAfter) : null,
	}
}
