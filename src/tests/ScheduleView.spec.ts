/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ScheduleView from '../components/ScheduleView.vue'
import { hourlySlots, occupancy, resource, schedule } from './fixtures/data.ts'

const api = vi.hoisted(() => ({
	slots: vi.fn(),
	occupancy: vi.fn(),
	blackoutPeriods: vi.fn(),
}))
vi.mock('../api/client.ts', () => ({ api }))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn() }))

describe('ScheduleView', () => {
	beforeEach(() => {
		vi.useFakeTimers({ now: new Date('2027-01-11T06:00:00Z'), toFake: ['Date'] })
		api.slots.mockResolvedValue(hourlySlots('2027-01-11', [10, 11]))
		api.occupancy.mockResolvedValue([occupancy()])
		api.blackoutPeriods.mockResolvedValue([])
	})

	it('loads the slots of today and their occupancy', async () => {
		const wrapper = mount(ScheduleView, { props: { schedule, resources: [resource()] } })
		await flushPromises()

		expect(api.slots).toHaveBeenCalledWith(1, '2027-01-11', 1)
		expect(api.occupancy).toHaveBeenCalledWith([10], '2027-01-11T10:00:00+01:00', '2027-01-11T12:00:00+01:00')
		expect(api.blackoutPeriods).toHaveBeenCalledWith([10], '2027-01-11T10:00:00+01:00', '2027-01-11T12:00:00+01:00')
		expect(wrapper.text()).toContain('Board meeting')
	})

	it('moves by the number of visible days', async () => {
		const wrapper = mount(ScheduleView, { props: { schedule: { ...schedule, daysVisible: 7 }, resources: [resource()] } })
		await flushPromises()
		// A week view starts on the schedule's first day of the week (Monday, 2027-01-11).
		expect(api.slots).toHaveBeenLastCalledWith(1, '2027-01-11', 7)

		await wrapper.get('[aria-label="Next period"]').trigger('click')
		await flushPromises()
		expect(api.slots).toHaveBeenLastCalledWith(1, '2027-01-18', 7)

		await wrapper.get('[aria-label="Previous period"]').trigger('click')
		await wrapper.get('[aria-label="Previous period"]').trigger('click')
		await flushPromises()
		expect(api.slots).toHaveBeenLastCalledWith(1, '2027-01-04', 7)
	})

	it('shows an empty state without resources and skips the occupancy request', async () => {
		const wrapper = mount(ScheduleView, { props: { schedule, resources: [] } })
		await flushPromises()

		expect(wrapper.text()).toContain('No resources')
		expect(api.occupancy).not.toHaveBeenCalled()
	})

	it('forwards selections and booking requests', async () => {
		const wrapper = mount(ScheduleView, { props: { schedule, resources: [resource()] } })
		await flushPromises()

		await wrapper.get('.day-grid__booking').trigger('click')
		expect(wrapper.emitted('select')).toHaveLength(1)
	})
})
