/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'

// Books an Interspace room by inviting it to an event over CalDAV, as the Calendar app does (#51).

const user = process.env.NEXTCLOUD_USER ?? 'admin'
const password = process.env.NEXTCLOUD_PASSWORD ?? ''
const calendar = process.env.NEXTCLOUD_CALENDAR ?? 'personal'
const OCS_HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const HALF_HOUR = 30 * 60 * 1000

interface Slot { start: string, end: string, bookable: boolean }
interface Resource { id: number, scheduleId: number, name: string, status: string, access: string | null, requiresApproval: boolean }
interface Occupancy { start: string, end: string, title: string | null }

test.use({ httpCredentials: { username: user, password, send: 'always' } })
test.skip(password === '', 'Set NEXTCLOUD_PASSWORD to run end-to-end tests')

/**
 * Data of an OCS response.
 *
 * @param request the API context
 * @param path path below /ocs/v2.php
 */
async function ocs<T>(request: APIRequestContext, path: string): Promise<T> {
	const response = await request.get(`/ocs/v2.php${path}`, { headers: OCS_HEADERS })
	expect(response.ok(), path).toBe(true)
	return (await response.json() as { ocs: { data: T } }).ocs.data
}

/**
 * iCalendar timestamp in UTC, e.g. 20271111T090000Z.
 *
 * @param time the instant
 */
function utc(time: Date): string {
	return time.toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '')
}

/**
 * A free, bookable slot in the coming weeks of a resource that books without approval.
 *
 * @param request the API context
 */
async function freeSlot(request: APIRequestContext): Promise<{ resource: Resource, slot: Slot }> {
	const resources = await ocs<Resource[]>(request, '/apps/interspace/api/v1/resources')
	const resource = resources.find((candidate) => candidate.status === 'available' && candidate.access === 'book' && !candidate.requiresApproval)
	test.skip(resource === undefined, 'The test user needs a bookable resource without approval')
	const from = new Date(Date.now() + 2 * 86_400_000).toISOString().slice(0, 10)
	const slots = await ocs<Slot[]>(request, `/apps/interspace/api/v1/schedules/${resource!.scheduleId}/slots?from=${from}&days=14`)
	const bookable = slots.filter((slot) => slot.bookable)
	const occupied = await ocs<Occupancy[]>(request, `/apps/interspace/api/v1/reservations?resourceIds[]=${resource!.id}&start=${encodeURIComponent(bookable[0]!.start)}&end=${encodeURIComponent(bookable.at(-1)!.end)}`)
	const slot = bookable.find((candidate) => !occupied.some((entry) => Date.parse(entry.start) < Date.parse(candidate.end) && Date.parse(entry.end) > Date.parse(candidate.start)))
	test.skip(slot === undefined, 'No free slot in the next two weeks')
	return { resource: resource!, slot: slot! }
}

/**
 * The calendar user address of a room principal, e.g. mailto:interspace-room-1@example.com.
 *
 * @param request the API context
 * @param resourceId Interspace resource ID
 */
async function roomAddress(request: APIRequestContext, resourceId: number): Promise<string> {
	const response = await request.fetch(`/remote.php/dav/principals/calendar-rooms/interspace-${resourceId}`, {
		method: 'PROPFIND',
		headers: { Depth: '0', 'Content-Type': 'application/xml' },
		data: '<d:propfind xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:prop><c:calendar-user-address-set/></d:prop></d:propfind>',
	})
	const address = /mailto:interspace-room-\d+@[^<\s]+/.exec(await response.text())?.[0]
	expect(address, 'room address').toBeDefined()
	return address!
}

/**
 * An event with the room as attendee.
 *
 * @param details the event
 * @param details.uid event UID
 * @param details.start start
 * @param details.end end
 * @param details.sequence revision
 * @param details.organizer organizer address
 * @param details.room room address
 * @param details.title summary
 */
function event(details: { uid: string, start: Date, end: Date, sequence: number, organizer: string, room: string, title: string }): string {
	return [
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Interspace//e2e//EN',
		'BEGIN:VEVENT',
		`UID:${details.uid}`,
		`SEQUENCE:${details.sequence}`,
		`DTSTAMP:${utc(new Date())}`,
		`DTSTART:${utc(details.start)}`,
		`DTEND:${utc(details.end)}`,
		`SUMMARY:${details.title}`,
		`ORGANIZER:${details.organizer}`,
		`ATTENDEE;PARTSTAT=ACCEPTED;ROLE=CHAIR:${details.organizer}`,
		`ATTENDEE;CUTYPE=ROOM;PARTSTAT=NEEDS-ACTION;RSVP=TRUE:${details.room}`,
		'END:VEVENT',
		'END:VCALENDAR',
		'',
	].join('\r\n')
}

/**
 * The room's answer in the stored event.
 *
 * @param request the API context
 * @param url the event's URL
 */
async function roomAnswer(request: APIRequestContext, url: string): Promise<string | undefined> {
	const ics = (await (await request.get(url)).text()).replace(/\r?\n[ \t]/g, '')
	return /^ATTENDEE;[^\n]*CUTYPE=ROOM[^\n]*PARTSTAT=([A-Z-]+)/m.exec(ics)?.[1] ?? /^ATTENDEE;[^\n]*PARTSTAT=([A-Z-]+)[^\n]*CUTYPE=ROOM/m.exec(ics)?.[1]
}

test('rooms invited from a calendar event are booked by Interspace rules', async ({ request }) => {
	const me = await ocs<{ email: string | null }>(request, '/cloud/user')
	test.skip(!me.email, 'The test user needs an email address to organize events')
	const organizer = `mailto:${me.email}`
	const { resource, slot } = await freeSlot(request)
	const start = new Date(slot.start)
	const end = new Date(slot.end)
	const room = await roomAddress(request, resource.id)
	const uid = `interspace-e2e-${Date.now()}`
	const title = `E2E calendar booking ${Date.now()}`
	const url = `/remote.php/dav/calendars/${user}/${calendar}/${uid}.ics`
	const headers = { 'Content-Type': 'text/calendar; charset=utf-8' }
	const occupancy = (): Promise<Occupancy[]> => ocs<Occupancy[]>(request, `/apps/interspace/api/v1/reservations?resourceIds[]=${resource.id}&start=${encodeURIComponent(slot.start)}&end=${encodeURIComponent(slot.end)}`)

	try {
		expect((await request.put(url, { headers, data: event({ uid, start, end, sequence: 0, organizer, room, title }) })).status()).toBe(201)
		expect(await roomAnswer(request, url)).toBe('ACCEPTED')
		expect((await occupancy()).map((entry) => entry.title)).toContain(title)

		// Half an hour later no longer fits the time slots: the room declines and the booking is released.
		const moved = { start: new Date(start.getTime() + HALF_HOUR), end: new Date(end.getTime() + HALF_HOUR) }
		expect((await request.put(url, { headers, data: event({ uid, ...moved, sequence: 1, organizer, room, title }) })).status()).toBe(204)
		expect(await roomAnswer(request, url)).toBe('DECLINED')
		expect((await occupancy()).map((entry) => entry.title)).not.toContain(title)

		expect((await request.put(url, { headers, data: event({ uid, start, end, sequence: 2, organizer, room, title }) })).status()).toBe(204)
		expect(await roomAnswer(request, url)).toBe('ACCEPTED')
	} finally {
		await request.delete(url)
	}
	expect((await occupancy()).map((entry) => entry.title)).not.toContain(title)
})
