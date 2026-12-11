/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { DOMWrapper, VueWrapper } from '@vue/test-utils'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ReservationSidebar from '../components/ReservationSidebar.vue'
import { accessory, attribute, occupancy, reservation, resource } from './fixtures/data.ts'

const api = vi.hoisted(() => ({ reservation: vi.fn(), deleteReservation: vi.fn(), approveReservation: vi.fn(), rejectReservation: vi.fn(), checkIn: vi.fn(), checkOut: vi.fn(), joinWaitlist: vi.fn() }))
const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('../api/client.ts', async (importOriginal) => ({ ...(await importOriginal<object>()), api }))
vi.mock('@nextcloud/dialogs', () => dialogs)

const details = reservation()

describe('ReservationSidebar', () => {
	beforeEach(() => {
		for (const mock of [api.reservation, api.deleteReservation, api.approveReservation, api.rejectReservation, api.checkIn, api.checkOut, api.joinWaitlist, dialogs.showError, dialogs.showSuccess]) {
			mock.mockReset()
		}
	})

	it('shows the details of reservations the user may see', async () => {
		api.reservation.mockResolvedValue(details)

		const wrapper = mount(ReservationSidebar, { props: { occupancy: occupancy(), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()

		expect(api.reservation).toHaveBeenCalledWith(100)
		const text = wrapper.text()
		for (const expected of ['Board meeting', 'Room A', 'REF', 'Quarterly numbers', 'Participants', 'Alice Example', 'Bob Example', 'Carol Example', 'invited', 'Guest', 'guest@example.com', 'Add to calendar (.ics)']) {
			expect(text).toContain(expected)
		}
	})

	it('lists booked accessories by name', async () => {
		api.reservation.mockResolvedValue(reservation({ accessories: [{ id: 7, quantity: 2 }] }))

		const wrapper = mount(ReservationSidebar, { props: { occupancy: occupancy(), resources: [resource()], timeZone: 'Europe/Berlin', accessories: [accessory()] } })
		await flushPromises()

		expect(wrapper.text()).toContain('Accessories')
		expect(wrapper.text()).toContain('2 × Projector')
	})

	it('lists the custom attributes the server sends', async () => {
		api.reservation.mockResolvedValue(reservation({ attributes: { 3: 'AB-123', 4: true, 5: 'Line 1\nLine 2' } }))
		const attributes = [attribute(), attribute({ id: 4, label: 'Recorded', type: 'checkbox' }), attribute({ id: 5, label: 'Agenda', type: 'multiline' }), attribute({ id: 6, label: 'Unset' })]

		const wrapper = mount(ReservationSidebar, { props: { occupancy: occupancy(), resources: [resource()], timeZone: 'Europe/Berlin', attributes } })
		await flushPromises()

		const terms = wrapper.findAll('.reservation-sidebar__attributes dt').map((term) => term.text())
		expect(terms).toEqual(['Agenda', 'Cost center', 'Recorded'])
		expect(wrapper.find('.reservation-sidebar__attributes').text()).toContain('AB-123')
		expect(wrapper.find('.reservation-sidebar__attributes').text()).toContain('Yes')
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

	it('opens the editor for reservations the user may change', async () => {
		api.reservation.mockResolvedValue(details)
		const wrapper = mount(ReservationSidebar, { props: { occupancy: occupancy(), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()

		await buttonOf(wrapper, 'Edit').trigger('click')
		expect(wrapper.emitted('edit')).toEqual([[details]])
		expect(wrapper.text()).not.toContain('Approve')

		api.reservation.mockResolvedValue(reservation({ canEdit: false }))
		const foreign = mount(ReservationSidebar, { props: { occupancy: occupancy({ id: 101 }), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()
		expect(foreign.text()).not.toContain('Edit')
		expect(foreign.text()).not.toContain('Cancel reservation')
	})

	it('cancels a series within the chosen scope', async () => {
		api.reservation.mockResolvedValue(reservation({ occurrences: 4 }))
		api.deleteReservation.mockResolvedValue(null)
		const wrapper = mount(ReservationSidebar, { attachTo: document.body, props: { occupancy: occupancy(), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()

		await buttonOf(wrapper, 'Cancel reservation').trigger('click')
		await flushPromises()
		const all = [...document.querySelectorAll<HTMLInputElement>('input[name="change-scope"]')].find((radio) => radio.value === 'all')
		all?.click()
		await flushPromises()
		document.querySelector('form')?.dispatchEvent(new Event('submit', { cancelable: true }))
		await flushPromises()

		expect(api.deleteReservation).toHaveBeenCalledWith(100, 'all')
		expect(dialogs.showSuccess).toHaveBeenCalledWith('Reservation cancelled')
		expect(wrapper.emitted('changed')).toHaveLength(1)
		wrapper.unmount()
	})

	it('lets resource administrators approve and reject pending reservations', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.reservation.mockResolvedValue(reservation({ status: 'pending', canEdit: false }))
		api.approveReservation.mockRejectedValueOnce(new ApiError('Already decided', 409, { message: 'Already decided' }))
		api.rejectReservation.mockResolvedValue(reservation({ status: 'rejected' }))
		const wrapper = mount(ReservationSidebar, {
			attachTo: document.body,
			props: { occupancy: occupancy({ status: 'pending' }), resources: [resource({ isAdmin: true })], timeZone: 'Europe/Berlin' },
		})
		await flushPromises()

		await buttonOf(wrapper, 'Approve').trigger('click')
		await flushPromises()
		expect(api.approveReservation).toHaveBeenCalledWith(100)
		expect(dialogs.showError).toHaveBeenCalledWith('Could not approve the reservation')

		await buttonOf(wrapper, 'Reject').trigger('click')
		await flushPromises()
		const reason = document.querySelector('textarea')
		if (reason) {
			reason.value = ' Room is closed '
			reason.dispatchEvent(new Event('input'))
		}
		document.querySelector('form')?.dispatchEvent(new Event('submit', { cancelable: true }))
		await flushPromises()

		expect(api.rejectReservation).toHaveBeenCalledWith(100, 'Room is closed')
		expect(wrapper.emitted('changed')).toHaveLength(1)
		wrapper.unmount()
	})

	it('hides decisions from people who do not administer the resource', async () => {
		api.reservation.mockResolvedValue(reservation({ status: 'pending' }))
		const wrapper = mount(ReservationSidebar, { props: { occupancy: occupancy({ status: 'pending' }), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()

		expect(wrapper.text()).not.toContain('Approve')
	})

	it('checks in and keeps the sidebar open', async () => {
		const { ApiError } = await import('../api/client.ts')
		const open = { checkedInAt: null, checkedOutAt: null, releaseAt: '2027-01-11T09:10:00+00:00', canCheckIn: true, canCheckOut: false }
		api.reservation.mockResolvedValue(reservation({ checkIn: open }))
		api.checkIn.mockRejectedValueOnce(new ApiError('Too early', 409, { message: 'Too early' }))
		api.checkIn.mockResolvedValueOnce(reservation({ checkIn: { ...open, checkedInAt: '2027-01-11T08:55:00+00:00', releaseAt: null, canCheckIn: false, canCheckOut: true } }))
		const wrapper = mount(ReservationSidebar, { props: { occupancy: occupancy(), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()

		expect(wrapper.text()).toContain('Released at')
		expect(wrapper.text()).not.toContain('Check out')
		await buttonOf(wrapper, 'Check in').trigger('click')
		await flushPromises()
		expect(dialogs.showError).toHaveBeenCalledWith('Could not check in')

		await buttonOf(wrapper, 'Check in').trigger('click')
		await flushPromises()
		expect(api.checkIn).toHaveBeenCalledWith(100)
		expect(dialogs.showSuccess).toHaveBeenCalledWith('Checked in')
		expect(wrapper.text()).toContain('Checked in at')
		expect(wrapper.emitted('changed')).toBeUndefined()
		expect(wrapper.findAll('button').some((button) => button.text() === 'Check in')).toBe(false)
	})

	it('checks out early and refreshes the schedule', async () => {
		api.reservation.mockResolvedValue(reservation({ checkIn: { checkedInAt: '2027-01-11T08:55:00+00:00', checkedOutAt: null, releaseAt: null, canCheckIn: false, canCheckOut: true } }))
		api.checkOut.mockResolvedValue(reservation())
		const wrapper = mount(ReservationSidebar, { props: { occupancy: occupancy(), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()

		await buttonOf(wrapper, 'Check out').trigger('click')
		await flushPromises()

		expect(api.checkOut).toHaveBeenCalledWith(100)
		expect(wrapper.emitted('changed')).toHaveLength(1)
	})

	it('hides check-in on resources that do not require it', async () => {
		api.reservation.mockResolvedValue(reservation())
		const wrapper = mount(ReservationSidebar, { props: { occupancy: occupancy(), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()

		expect(wrapper.text()).not.toContain('Check-in')
	})

	it('lets people wait for a time somebody else booked', async () => {
		const booked = occupancy({ title: null, reference: null, owner: null, isOwner: false, canEdit: false, start: '2099-01-11T09:00:00+00:00', end: '2099-01-11T10:00:00+00:00', resourceIds: [10, 11] })
		api.joinWaitlist.mockResolvedValue({ id: 1 })
		const wrapper = mount(ReservationSidebar, { props: { occupancy: booked, resources: [resource(), resource({ id: 11, access: 'view' })], timeZone: 'Europe/Berlin' } })
		await flushPromises()

		await buttonOf(wrapper, 'Notify me when it becomes free').trigger('click')
		await flushPromises()

		expect(api.joinWaitlist.mock.calls).toEqual([[10, '2099-01-11T09:00:00+00:00', '2099-01-11T10:00:00+00:00']])
		expect(dialogs.showSuccess).toHaveBeenCalledWith('You will get a mail once this time is free')
		expect(wrapper.text()).toContain('You are on the waitlist for this time.')
	})

	it('offers no waitlist for own, past or unbookable reservations', async () => {
		const { ApiError } = await import('../api/client.ts')
		const future = { title: null, reference: null, owner: null, isOwner: false, canEdit: false, start: '2099-01-11T09:00:00+00:00', end: '2099-01-11T10:00:00+00:00' }
		for (const [props, resources] of [
			[{ ...future, isOwner: true }, [resource()]],
			[{ ...future, start: '2000-01-11T09:00:00+00:00' }, [resource()]],
			[future, [resource({ access: 'view' })]],
		] as const) {
			const wrapper = mount(ReservationSidebar, { props: { occupancy: occupancy(props), resources: [...resources], timeZone: 'Europe/Berlin' } })
			await flushPromises()
			expect(wrapper.text()).not.toContain('Notify me')
			wrapper.unmount()
		}

		api.joinWaitlist.mockRejectedValue(new ApiError('free', 400, { message: 'free', errors: [{ field: 'start', code: 'already_free', message: 'free' }] }))
		const wrapper = mount(ReservationSidebar, { props: { occupancy: occupancy(future), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()
		await buttonOf(wrapper, 'Notify me when it becomes free').trigger('click')
		await flushPromises()
		expect(dialogs.showError).toHaveBeenCalledWith('This time is free, you can book it right away')
	})

	it('shows the reminders', async () => {
		api.reservation.mockResolvedValue(reservation({ reminders: { beforeStart: 1440, beforeEnd: null } }))
		const wrapper = mount(ReservationSidebar, { props: { occupancy: occupancy(), resources: [resource()], timeZone: 'Europe/Berlin' } })
		await flushPromises()

		expect(wrapper.text()).toContain('Reminders')
		expect(wrapper.text()).toContain('1 day before the start')
	})
})

/**
 * @param wrapper the mounted sidebar
 * @param text visible text of the button
 */
function buttonOf(wrapper: VueWrapper, text: string): DOMWrapper<Element> {
	const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
	if (!found) {
		throw new Error(`No button ${text}`)
	}
	return found
}
