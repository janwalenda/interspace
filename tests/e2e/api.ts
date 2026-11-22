/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'

// Helpers for tests that prepare their own data through the Interspace API.

export const OCS_HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const API = '/ocs/v2.php/apps/interspace/api/v1'
const DAY = 86_400_000

export interface Slot { start: string, end: string, bookable: boolean }
export interface Schedule { id: number, daysVisible: number }
export interface Resource { id: number, scheduleId: number, name: string, status: string, access: string | null, requiresApproval: boolean }
export interface Occupancy { id: number, start: string, end: string, title: string | null }

/**
 * Data of an OCS response.
 *
 * @param request the API context
 * @param path path below /ocs/v2.php
 */
export async function ocs<T>(request: APIRequestContext, path: string): Promise<T> {
	const response = await request.get(`/ocs/v2.php${path}`, { headers: OCS_HEADERS })
	expect(response.ok(), path).toBe(true)
	return (await response.json() as { ocs: { data: T } }).ocs.data
}

/**
 * A free, bookable future slot of a resource that books without approval. Skips the test if
 * there is none.
 *
 * @param request the API context
 * @param window where to look
 * @param window.firstSchedule only in the schedule the app shows first
 * @param window.daysAhead first day to look at, counted from today
 * @param window.days number of days to look at; defaults to the days the schedule shows at once
 */
export async function freeSlot(request: APIRequestContext, window: { firstSchedule?: boolean, daysAhead?: number, days?: number } = {}): Promise<{ resource: Resource, slot: Slot }> {
	const schedules = await ocs<Schedule[]>(request, '/apps/interspace/api/v1/schedules')
	const schedule = window.firstSchedule ? schedules[0] : undefined
	const resources = await ocs<Resource[]>(request, '/apps/interspace/api/v1/resources')
	const resource = resources.find((candidate) => candidate.status === 'available' && candidate.access === 'book' && !candidate.requiresApproval
		&& (schedule === undefined || candidate.scheduleId === schedule.id))
	test.skip(resource === undefined, 'The test user needs a bookable resource without approval')
	const from = new Date(Date.now() + (window.daysAhead ?? 0) * DAY).toISOString().slice(0, 10)
	const days = window.days ?? schedule?.daysVisible ?? 14
	const slots = (await ocs<Slot[]>(request, `/apps/interspace/api/v1/schedules/${resource!.scheduleId}/slots?from=${from}&days=${days}`))
		.filter((slot) => slot.bookable && Date.parse(slot.start) > Date.now())
	test.skip(slots.length === 0, 'No bookable slot in the time to look at')
	const occupied = await ocs<Occupancy[]>(request, `/apps/interspace/api/v1/reservations?resourceIds[]=${resource!.id}&start=${encodeURIComponent(slots[0]!.start)}&end=${encodeURIComponent(slots.at(-1)!.end)}`)
	const slot = slots.find((candidate) => !occupied.some((entry) => Date.parse(entry.start) < Date.parse(candidate.end) && Date.parse(entry.end) > Date.parse(candidate.start)))
	test.skip(slot === undefined, 'No free slot in the time to look at')
	return { resource: resource!, slot: slot! }
}

/**
 * Book a slot and return the ID of its reservation.
 *
 * @param request the API context
 * @param resourceId the resource
 * @param slot the slot
 * @param title title of the reservation
 */
export async function book(request: APIRequestContext, resourceId: number, slot: Slot, title: string): Promise<number> {
	const response = await request.post(`${API}/reservations`, {
		headers: { ...OCS_HEADERS, 'Content-Type': 'application/json' },
		data: { resourceIds: [resourceId], title, start: slot.start, end: slot.end },
	})
	expect(response.status(), 'booking').toBe(201)
	return (await response.json() as { ocs: { data: { id: number } } }).ocs.data.id
}

/**
 * Cancel a whole reservation series.
 *
 * @param request the API context
 * @param reservationId ID of an occurrence
 */
export async function cancel(request: APIRequestContext, reservationId: number): Promise<void> {
	await request.delete(`${API}/reservations/${reservationId}?scope=all`, { headers: OCS_HEADERS })
}
