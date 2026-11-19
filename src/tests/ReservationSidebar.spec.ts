/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Reservation } from '../api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ReservationSidebar from '../components/ReservationSidebar.vue'
import { occupancy, resource } from './fixtures/data.ts'

const api = vi.hoisted(() => ({ reservation: vi.fn() }))
const dialogs = vi.hoisted(() => ({ showError: vi.fn() }))
vi.mock('../api/client.ts', async (importOriginal) => ({ ...(await importOriginal<object>()), api }))
vi.mock('@nextcloud/dialogs', () => dialogs)

const details: Reservation = {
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
	canEdit: true,
}

describe('ReservationSidebar', () => {
	beforeEach(() => {
		api.reservation.mockReset()
		dialogs.showError.mockReset()
	})

	it('shows the details of reservations the user may see', async () => {
		api.reservation.mockResolvedValue(details)

		const wrapper = mount(ReservationSidebar, { props: { occupancy: occupancy(), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()

		expect(api.reservation).toHaveBeenCalledWith(100)
		const text = wrapper.text()
		for (const expected of ['Board meeting', 'Room A', 'REF', 'Quarterly numbers', 'Participants', 'invited', 'Guest', 'guest@example.com', 'Add to calendar (.ics)']) {
			expect(text).toContain(expected)
		}
	})

	it('only shows that the time is booked when details are hidden', async () => {
		const wrapper = mount(ReservationSidebar, { props: { occupancy: occupancy({ title: null, reference: null, owner: null }), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()

		expect(api.reservation).not.toHaveBeenCalled()
		expect(wrapper.text()).toContain('This time is booked by someone else.')
		expect(wrapper.text()).toContain('Reserved')
	})

	it('reports loading errors except for reservations that disappeared', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.reservation.mockRejectedValueOnce(new ApiError('gone', 404, null))
		mount(ReservationSidebar, { props: { occupancy: occupancy(), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()
		expect(dialogs.showError).not.toHaveBeenCalled()

		api.reservation.mockRejectedValueOnce(new ApiError('broken', 500, null))
		mount(ReservationSidebar, { props: { occupancy: occupancy({ id: 101 }), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()
		expect(dialogs.showError).toHaveBeenCalledOnce()
	})
})
