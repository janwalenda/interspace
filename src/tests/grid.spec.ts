/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { buildDayGrids, localDate } from '../schedule/grid.ts'
import { hourlySlots, occupancy, resource } from './fixtures/data.ts'

const BEFORE = Date.parse('2027-01-10T00:00:00Z')

describe('buildDayGrids', () => {
	it('groups slots by local day', () => {
		const slots = [...hourlySlots('2027-01-11', [8, 9]), ...hourlySlots('2027-01-12', [8])]

		const grids = buildDayGrids(slots, [resource()], [], BEFORE)

		expect(grids.map((grid) => [grid.date, grid.columns.length])).toEqual([['2027-01-11', 2], ['2027-01-12', 1]])
	})

	it('merges consecutive slots of one reservation', () => {
		// The reservation covers 10:00-12:00 Berlin time.
		const grids = buildDayGrids(hourlySlots('2027-01-11', [8, 9, 10, 11, 12]), [resource()], [occupancy()], BEFORE)

		const cells = grids[0]?.rows[0]?.cells ?? []
		expect(cells.map((cell) => [cell.kind, cell.span])).toEqual([['free', 1], ['free', 1], ['booked', 2], ['free', 1]])
		expect(cells[2]?.start).toBe('2027-01-11T10:00:00+01:00')
		expect(cells[2]?.end).toBe('2027-01-11T12:00:00+01:00')
	})

	it('marks blackouts, merges their slots and lets kept reservations show through', () => {
		const maintenance = { blackoutId: 5, title: 'Maintenance', resourceIds: [10], start: '2027-01-11T07:00:00+00:00', end: '2027-01-11T10:00:00+00:00' }
		const kept = occupancy({ start: '2027-01-11T09:00:00+00:00', end: '2027-01-11T10:00:00+00:00' })

		const grids = buildDayGrids(hourlySlots('2027-01-11', [8, 9, 10, 11]), [resource(), resource({ id: 11 })], [kept], BEFORE, [maintenance])

		const cells = grids[0]?.rows[0]?.cells ?? []
		expect(cells.map((cell) => [cell.kind, cell.span])).toEqual([['blackout', 2], ['booked', 1], ['free', 1]])
		expect(cells[0]?.blackout?.title).toBe('Maintenance')
		expect(cells[0]?.end).toBe('2027-01-11T10:00:00+01:00')
		expect(grids[0]?.rows[1]?.cells.map((cell) => cell.kind)).toEqual(['free', 'free', 'free', 'free'])
	})

	it('keeps neighbouring blackout occurrences apart', () => {
		const first = { blackoutId: 5, title: 'Cleaning', resourceIds: [10], start: '2027-01-11T07:00:00+00:00', end: '2027-01-11T08:00:00+00:00' }
		const second = { ...first, start: '2027-01-11T08:00:00+00:00', end: '2027-01-11T09:00:00+00:00' }

		const cells = buildDayGrids(hourlySlots('2027-01-11', [8, 9]), [resource()], [], BEFORE, [first, second])[0]?.rows[0]?.cells ?? []

		expect(cells.map((cell) => [cell.kind, cell.span])).toEqual([['blackout', 1], ['blackout', 1]])
	})

	it('keeps neighbouring reservations apart', () => {
		const first = occupancy({ id: 1, start: '2027-01-11T08:00:00+00:00', end: '2027-01-11T09:00:00+00:00' })
		const second = occupancy({ id: 2, start: '2027-01-11T09:00:00+00:00', end: '2027-01-11T10:00:00+00:00' })

		const cells = buildDayGrids(hourlySlots('2027-01-11', [9, 10]), [resource()], [first, second], BEFORE)[0]?.rows[0]?.cells ?? []

		expect(cells.map((cell) => cell.reservation?.id)).toEqual([1, 2])
	})

	it('only places reservations on their resources', () => {
		const rows = buildDayGrids(hourlySlots('2027-01-11', [10]), [resource(), resource({ id: 11, name: 'Room B' })], [occupancy()], BEFORE)[0]?.rows ?? []

		expect(rows.map((row) => row.cells[0]?.kind)).toEqual(['booked', 'free'])
	})

	it('marks closed, unavailable and past cells', () => {
		const slots = hourlySlots('2027-01-11', [8, 9, 10], [9])
		const now = Date.parse('2027-01-11T08:30:00Z')

		const grid = buildDayGrids(slots, [
			resource(),
			resource({ id: 11, status: 'unavailable' }),
			resource({ id: 12, access: 'view' }),
		], [], now)[0]

		expect(grid?.rows.map((row) => row.cells.map((cell) => cell.kind))).toEqual([
			['past', 'closed', 'free'],
			['past', 'closed', 'unavailable'],
			['past', 'closed', 'unavailable'],
		])
	})

	it('shows bookings even in the past or on unavailable resources', () => {
		const grid = buildDayGrids(hourlySlots('2027-01-11', [10]), [resource({ status: 'unavailable' })], [occupancy()], Date.parse('2027-02-01T00:00:00Z'))[0]

		expect(grid?.rows[0]?.cells[0]?.kind).toBe('booked')
	})

	it('reads the local date from the offset time', () => {
		expect(localDate('2027-01-11T23:30:00+01:00')).toBe('2027-01-11')
	})
})
