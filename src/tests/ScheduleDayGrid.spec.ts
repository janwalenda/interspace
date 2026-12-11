/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import ScheduleDayGrid from '../components/ScheduleDayGrid.vue'
import { buildDayGrids } from '../schedule/grid.ts'
import { hourlySlots, occupancy, resource } from './fixtures/data.ts'

const BEFORE = Date.parse('2027-01-10T00:00:00Z')

/**
 * Mount a day grid for Room A from 08:00 to 13:00 with a reservation from 10:00 to 12:00.
 *
 * @param entries occupancy to show
 */
function mountGrid(entries = [occupancy()]) {
	const grid = buildDayGrids(hourlySlots('2027-01-11', [8, 9, 10, 11, 12], [9]), [resource()], entries, BEFORE)[0]
	if (!grid) {
		throw new Error('No grid')
	}
	return mount(ScheduleDayGrid, { props: { grid, timeZone: 'Europe/Berlin' } })
}

describe('ScheduleDayGrid', () => {
	it('renders slot columns and merges a reservation over its slots', () => {
		const wrapper = mountGrid()

		expect(wrapper.findAll('thead th')).toHaveLength(6)
		const booked = wrapper.get('.day-grid__cell--booked')
		expect(booked.attributes('colspan')).toBe('2')
		expect(booked.text()).toContain('Board meeting')
		expect(wrapper.findAll('.day-grid__cell--closed')).toHaveLength(1)
		expect(wrapper.findAll('.day-grid__free')).toHaveLength(2)
	})

	it('emits the reservation when a booking is clicked', async () => {
		const wrapper = mountGrid()

		await wrapper.get('.day-grid__booking').trigger('click')

		expect(wrapper.emitted('select')?.[0]?.[0]).toMatchObject({ id: 100 })
	})

	it('emits resource and slot when a free cell is clicked', async () => {
		const wrapper = mountGrid()

		await wrapper.get('.day-grid__free').trigger('click')

		const [bookedResource, start, end] = wrapper.emitted('book')?.[0] ?? []
		expect(bookedResource).toMatchObject({ id: 10 })
		expect(start).toBe('2027-01-11T08:00:00+01:00')
		expect(end).toBe('2027-01-11T09:00:00+01:00')
	})

	it('labels cells for screen readers and marks pending requests', () => {
		const wrapper = mountGrid([occupancy({ title: null, status: 'pending' })])

		const booking = wrapper.get('.day-grid__booking')
		expect(booking.attributes('aria-label')).toContain('reserved')
		expect(booking.text()).toContain('Reserved')
		expect(booking.attributes('aria-label')).toContain('pending approval')
		expect(wrapper.get('.day-grid__free').attributes('aria-label')).toContain('Book Room A')
	})

	it('shows blackouts with their title', () => {
		const grid = buildDayGrids(hourlySlots('2027-01-11', [8, 9]), [resource()], [], BEFORE, [
			{ blackoutId: 5, title: 'Maintenance', resourceIds: [10], start: '2027-01-11T07:00:00+00:00', end: '2027-01-11T09:00:00+00:00' },
		])[0]
		const wrapper = mount(ScheduleDayGrid, { props: { grid: grid!, timeZone: 'Europe/Berlin' } })

		const blackout = wrapper.get('.day-grid__blackout')
		expect(blackout.text()).toBe('Maintenance')
		expect(blackout.attributes('aria-label')).toContain('Room A')
		expect(blackout.attributes('aria-label')).toContain('not available (Maintenance)')
		expect(wrapper.get('.day-grid__cell--blackout').attributes('colspan')).toBe('2')
	})

	it('explains days without slots', () => {
		const wrapper = mount(ScheduleDayGrid, { props: { grid: { date: '2027-01-16', columns: [], rows: [] }, timeZone: 'Europe/Berlin' } })

		expect(wrapper.text()).toContain('No bookable times on this day')
		expect(wrapper.find('table').exists()).toBe(false)
	})
})
