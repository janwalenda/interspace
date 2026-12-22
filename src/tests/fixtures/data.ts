/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Accessory, Attribute, GeneratedSlot, Occupancy, Reservation, Resource, Schedule } from '../../api/types.ts'

export const schedule: Schedule = {
	id: 1,
	areaId: null,
	name: 'Main building',
	description: null,
	timezone: 'Europe/Berlin',
	weekStart: 1,
	daysVisible: 1,
}

/**
 * A resource with sensible defaults.
 *
 * @param overrides fields to change
 */
export function resource(overrides: Partial<Resource> = {}): Resource {
	return {
		id: 10,
		scheduleId: 1,
		typeId: null,
		groupId: null,
		name: 'Room A',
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
		access: 'book',
		isAdmin: false,
		attributes: {},
		...overrides,
	}
}

/**
 * Hourly slots of one day in Berlin winter time (UTC+1).
 *
 * @param date local date (YYYY-MM-DD)
 * @param hours start hours of the slots
 * @param unbookableHours hours whose slot is not bookable
 */
export function hourlySlots(date: string, hours: number[], unbookableHours: number[] = []): GeneratedSlot[] {
	const pad = (hour: number): string => String(hour).padStart(2, '0')
	return hours.map((hour) => ({
		start: `${date}T${pad(hour)}:00:00+01:00`,
		end: `${date}T${pad(hour + 1)}:00:00+01:00`,
		bookable: !unbookableHours.includes(hour),
		label: null,
	}))
}

/**
 * An occupancy entry with sensible defaults.
 *
 * @param overrides fields to change
 */
export function occupancy(overrides: Partial<Occupancy> = {}): Occupancy {
	return {
		id: 100,
		seriesId: 50,
		resourceIds: [10],
		start: '2027-01-11T09:00:00+00:00',
		end: '2027-01-11T11:00:00+00:00',
		status: 'approved',
		isRecurring: false,
		reference: 'REF',
		title: 'Board meeting',
		owner: 'alice',
		isOwner: true,
		canEdit: true,
		...overrides,
	}
}

/**
 * An optional text attribute of reservations.
 *
 * @param overrides fields to change
 */
export function attribute(overrides: Partial<Attribute> = {}): Attribute {
	return {
		id: 3,
		entity: 'reservation',
		type: 'text',
		label: 'Cost center',
		required: false,
		pattern: null,
		options: [],
		adminOnly: false,
		sortOrder: 0,
		...overrides,
	}
}

/**
 * An unlimited accessory that goes with every resource.
 *
 * @param overrides fields to change
 */
export function accessory(overrides: Partial<Accessory> = {}): Accessory {
	return {
		id: 7,
		name: 'Projector',
		description: null,
		quantity: null,
		resources: [],
		...overrides,
	}
}

/**
 * Reservation details with sensible defaults.
 *
 * @param overrides fields to change
 */
export function reservation(overrides: Partial<Reservation> = {}): Reservation {
	return {
		id: 100,
		seriesId: 50,
		reference: 'REF',
		title: 'Board meeting',
		description: 'Quarterly numbers',
		start: '2027-01-11T09:00:00+00:00',
		end: '2027-01-11T11:00:00+00:00',
		status: 'approved',
		resourceIds: [10],
		recurrence: null,
		occurrences: 1,
		owner: 'alice',
		participants: ['bob'],
		invitees: ['carol'],
		guests: [{ email: 'guest@example.com', name: 'Guest' }],
		accessories: [],
		attributes: {},
		canEdit: true,
		displayNames: { alice: 'Alice Example', bob: 'Bob Example', carol: 'Carol Example' },
		reminders: { beforeStart: null, beforeEnd: null },
		checkIn: null,
		...overrides,
	}
}
