/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { BlackoutPeriod, GeneratedSlot, Occupancy, Resource } from '../api/types.ts'

/**
 * What a cell of the schedule grid shows.
 * - free: bookable by the current user
 * - booked: occupied by a reservation (approved or pending)
 * - blackout: the resource is blocked, e.g. for maintenance
 * - closed: the slot itself is not bookable (e.g. lunch break)
 * - unavailable: the resource cannot be booked by the current user (status or permission)
 * - past: the slot has already ended
 */
export type CellKind = 'free' | 'booked' | 'blackout' | 'closed' | 'unavailable' | 'past'

export interface GridCell {
	kind: CellKind
	/** Number of slot columns this cell covers; consecutive slots of one reservation are merged. */
	span: number
	/** Start of the first and end of the last covered slot (ISO 8601 with schedule offset). */
	start: string
	end: string
	reservation: Occupancy | null
	blackout: BlackoutPeriod | null
}

export interface GridRow {
	resource: Resource
	cells: GridCell[]
}

export interface DayGrid {
	/** Local date in the schedule time zone (YYYY-MM-DD). */
	date: string
	columns: GeneratedSlot[]
	rows: GridRow[]
}

/**
 * Arrange generated slots, resources and occupancy into one grid per day.
 *
 * @param slots slots of consecutive days in the schedule time zone, ordered by start
 * @param resources rows, in display order
 * @param occupancy reservations overlapping the slots
 * @param now current time in milliseconds since the epoch
 * @param blackouts blackout periods overlapping the slots
 */
export function buildDayGrids(slots: GeneratedSlot[], resources: Resource[], occupancy: Occupancy[], now: number, blackouts: BlackoutPeriod[] = []): DayGrid[] {
	const days = new Map<string, GeneratedSlot[]>()
	for (const slot of slots) {
		const date = localDate(slot.start)
		days.set(date, [...(days.get(date) ?? []), slot])
	}
	return [...days.entries()].map(([date, columns]) => ({
		date,
		columns,
		rows: resources.map((resource) => ({ resource, cells: rowCells(columns, resource, occupancy, blackouts, now) })),
	}))
}

/**
 * The local calendar date of an ISO 8601 time with offset, e.g. 2026-11-20 for 2026-11-20T08:00:00+01:00.
 *
 * @param isoWithOffset ISO 8601 time with UTC offset
 */
export function localDate(isoWithOffset: string): string {
	return isoWithOffset.slice(0, 10)
}

/**
 * Cells of one resource row; consecutive slots of the same reservation or blackout are merged.
 * Reservations kept during a blackout are shown instead of the blackout.
 *
 * @param columns slots of one day
 * @param resource resource of the row
 * @param occupancy reservations to place
 * @param blackouts blackout periods to place
 * @param now current time in milliseconds since the epoch
 */
function rowCells(columns: GeneratedSlot[], resource: Resource, occupancy: Occupancy[], blackouts: BlackoutPeriod[], now: number): GridCell[] {
	const bookable = resource.status === 'available' && resource.access === 'book'
	const cells: GridCell[] = []
	for (const slot of columns) {
		const start = Date.parse(slot.start)
		const end = Date.parse(slot.end)
		const reservation = occupancy.find((entry) => entry.resourceIds.includes(resource.id)
			&& Date.parse(entry.start) < end && Date.parse(entry.end) > start) ?? null

		const blackout = reservation === null
			? blackouts.find((period) => period.resourceIds.includes(resource.id) && Date.parse(period.start) < end && Date.parse(period.end) > start) ?? null
			: null

		const previous = cells.at(-1)
		const sameReservation = reservation !== null && previous?.reservation?.id === reservation.id
		const sameBlackout = blackout !== null && previous?.blackout?.blackoutId === blackout.blackoutId && previous.blackout.start === blackout.start
		if (sameReservation || sameBlackout) {
			previous!.span += 1
			previous!.end = slot.end
			continue
		}
		cells.push({ kind: cellKind(slot, reservation, blackout, bookable, end, now), span: 1, start: slot.start, end: slot.end, reservation, blackout })
	}
	return cells
}

/**
 * Classify a single, not merged cell.
 *
 * @param slot slot of the cell
 * @param reservation reservation occupying the slot, if any
 * @param blackout blackout covering the slot, if any
 * @param bookable whether the user may book the resource
 * @param end end of the slot in milliseconds since the epoch
 * @param now current time in milliseconds since the epoch
 */
function cellKind(slot: GeneratedSlot, reservation: Occupancy | null, blackout: BlackoutPeriod | null, bookable: boolean, end: number, now: number): CellKind {
	if (reservation !== null) {
		return 'booked'
	}
	if (blackout !== null) {
		return 'blackout'
	}
	if (end <= now) {
		return 'past'
	}
	if (!slot.bookable) {
		return 'closed'
	}
	return bookable ? 'free' : 'unavailable'
}
