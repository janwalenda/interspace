/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'
import type { Accessory, Attribute, Reservation, Resource } from '../api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import NcChip from '@nextcloud/vue/components/NcChip'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcSelectUsers from '@nextcloud/vue/components/NcSelectUsers'
import ReservationDialog from '../components/ReservationDialog.vue'
import { accessory, attribute, reservation, resource, schedule } from './fixtures/data.ts'

const api = vi.hoisted(() => ({ createReservation: vi.fn(), updateReservation: vi.fn(), searchUsers: vi.fn(), joinWaitlist: vi.fn() }))
const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('../api/client.ts', async (importOriginal) => ({ ...(await importOriginal<object>()), api }))
vi.mock('@nextcloud/dialogs', () => dialogs)

const SLOT = { resourceId: 10, start: '2027-01-11T09:00:00+00:00', end: '2027-01-11T10:00:00+00:00' }

let wrapper: VueWrapper | null = null

/**
 * Mount the dialog into the document, where NcDialog renders.
 *
 * @param props the dialog's props besides the schedule
 * @param props.resources resources of the schedule
 * @param props.slot free slot to book
 * @param props.reservation reservation to change
 * @param props.accessories all accessories
 * @param props.attributes all custom attributes
 */
async function open(props: { resources?: Resource[], slot?: typeof SLOT, reservation?: Reservation, accessories?: Accessory[], attributes?: Attribute[] }): Promise<VueWrapper> {
	wrapper = mount(ReservationDialog, { attachTo: document.body, props: { schedule, resources: [resource()], ...props } })
	await flushPromises()
	return wrapper
}

/**
 * @param label visible label of the input
 */
function input(label: string): HTMLInputElement | HTMLTextAreaElement {
	const element = [...document.querySelectorAll('label')].find((candidate) => candidate.textContent?.trim() === label)
	const target = element?.htmlFor ? document.getElementById(element.htmlFor) : null
	if (!(target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement)) {
		throw new Error(`No input labelled ${label}`)
	}
	return target
}

/**
 * Submit the dialog's form.
 */
async function submit(): Promise<void> {
	document.querySelector('form')?.dispatchEvent(new Event('submit', { cancelable: true }))
	await flushPromises()
}

/**
 * @param text visible text of the button
 */
function button(text: string): HTMLButtonElement {
	const found = [...document.querySelectorAll('button')].find((candidate) => candidate.textContent?.trim() === text)
	if (!found) {
		throw new Error(`No button ${text}`)
	}
	return found
}

describe('ReservationDialog', () => {
	beforeEach(() => {
		api.createReservation.mockReset()
		api.updateReservation.mockReset()
		api.searchUsers.mockReset()
		api.joinWaitlist.mockReset()
		dialogs.showSuccess.mockReset()
	})

	afterEach(() => {
		wrapper?.unmount()
		wrapper = null
	})

	it('books the selected slot', async () => {
		const created = reservation({ title: 'Planning' })
		api.createReservation.mockResolvedValue(created)
		const dialog = await open({ slot: SLOT })

		expect(document.body.textContent).toContain('New reservation')
		expect(document.body.textContent).toContain('Times are in Europe/Berlin')
		const title = input('Title')
		title.value = 'Planning'
		title.dispatchEvent(new Event('input'))
		const guest = input('Invite guests by email')
		guest.value = 'Guest@Example.com'
		guest.dispatchEvent(new Event('input'))
		guest.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }))
		await flushPromises()
		expect(document.body.textContent).toContain('guest@example.com')
		await submit()

		expect(api.createReservation).toHaveBeenCalledWith({
			resourceIds: [10],
			title: 'Planning',
			description: null,
			start: '2027-01-11T10:00:00+01:00',
			end: '2027-01-11T11:00:00+01:00',
			recurrence: null,
			participants: [],
			invitees: [],
			guests: [{ email: 'guest@example.com', name: null }],
			accessories: [],
			attributes: {},
			reminders: { beforeStart: null, beforeEnd: null },
		})
		expect(dialog.emitted('saved')).toEqual([[created]])
	})

	it('books accessories that go with the resources', async () => {
		api.createReservation.mockResolvedValue(reservation())
		const accessories = [
			accessory({ quantity: 3 }),
			accessory({ id: 8, name: 'Cable', resources: [{ resourceId: 99, minQuantity: null, maxQuantity: null }] }),
			accessory({ id: 9, name: 'Adapter', resources: [{ resourceId: 10, minQuantity: 1, maxQuantity: 2 }] }),
		]
		await open({ slot: SLOT, accessories })

		expect(document.body.textContent).toContain('Accessories')
		expect(document.body.textContent).toContain('3 in stock')
		expect(document.body.textContent).toContain('at least 1, at most 2')
		expect(document.body.textContent).not.toContain('Cable')
		// The resource requires an adapter, so one is preselected.
		expect(input('Adapter').value).toBe('1')
		const projector = input('Projector')
		expect(projector.value).toBe('0')
		projector.value = '2'
		projector.dispatchEvent(new Event('input'))
		await flushPromises()
		await submit()

		expect(api.createReservation).toHaveBeenCalledWith(expect.objectContaining({ accessories: [{ id: 7, quantity: 2 }, { id: 9, quantity: 1 }] }))
	})

	it('shows the accessories of a reservation and hides the section without any', async () => {
		await open({ reservation: reservation({ accessories: [{ id: 7, quantity: 2 }] }), accessories: [accessory()] })
		expect(input('Projector').value).toBe('2')

		wrapper?.unmount()
		await open({ slot: SLOT })
		expect(document.body.textContent).not.toContain('Accessories')
	})

	it('fills in custom attributes and shows their errors', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.createReservation.mockRejectedValue(new ApiError('Invalid input', 400, {
			message: 'Invalid input',
			errors: [{ field: 'attributes.3', code: 'pattern_mismatch', message: 'x' }],
		}))
		const attributes = [attribute({ required: true }), attribute({ id: 4, label: 'Internal note', adminOnly: true }), attribute({ id: 5, entity: 'resource', label: 'Seats' })]
		await open({ slot: SLOT, attributes })

		expect(document.body.textContent).not.toContain('Internal note')
		expect(document.body.textContent).not.toContain('Seats')
		const costCenter = input('Cost center (required)')
		costCenter.value = 'ab'
		costCenter.dispatchEvent(new Event('input'))
		await flushPromises()
		await submit()

		expect(api.createReservation).toHaveBeenCalledWith(expect.objectContaining({ attributes: { 3: 'ab' } }))
		expect(document.body.textContent).toContain('This value does not have the expected format')
	})

	it('shows admin-only attributes to administrators of the resource', async () => {
		await open({ reservation: reservation({ attributes: { 4: 'Invoice sent' } }), resources: [resource({ isAdmin: true })], attributes: [attribute({ id: 4, label: 'Internal note', adminOnly: true })] })

		expect(input('Internal note').value).toBe('Invoice sent')
	})

	it('rejects implausible guest addresses before sending', async () => {
		await open({ slot: SLOT })
		const guest = input('Invite guests by email')
		guest.value = 'not an address'
		guest.dispatchEvent(new Event('input'))
		guest.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }))
		await flushPromises()

		expect(document.body.textContent).toContain('Enter a valid email address')
	})

	it('shows field errors next to the fields', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.createReservation.mockRejectedValue(new ApiError('Invalid input', 400, {
			message: 'Invalid input',
			errors: [{ field: 'recurrence', code: 'invalid_recurrence', message: 'The interval must be between 1 and 99' }],
		}))
		const dialog = await open({ slot: SLOT })
		await submit()

		expect(document.body.textContent).toContain('Check the repetition: it needs an end and an interval between 1 and 99')
		expect(dialog.emitted('saved')).toBeUndefined()
	})

	it('explains rule violations', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.createReservation.mockRejectedValue(new ApiError('Not allowed', 409, {
			message: 'Not allowed',
			violations: [{ code: 'conflict', message: 'Room A is already booked at this time', resourceId: 10, start: null, parameters: {} }],
		}))
		await open({ slot: SLOT })
		await submit()

		expect(document.body.textContent).toContain('This booking is not possible')
		expect(document.body.textContent).toContain('Room A is already booked at this time')
	})

	it('offers the waitlist when only booked times stand in the way', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.createReservation.mockRejectedValue(new ApiError('Not allowed', 409, {
			message: 'Not allowed',
			violations: [{ code: 'conflict', message: 'Room A is already booked at this time', resourceId: 10, start: null, parameters: {} }],
		}))
		api.joinWaitlist.mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce({ id: 1 })
		const dialog = await open({ slot: SLOT })
		await submit()

		waitButton()?.click()
		await flushPromises()
		expect(document.body.textContent).toContain('Could not join the waitlist')
		expect(dialog.emitted('close')).toBeUndefined()

		waitButton()?.click()
		await flushPromises()
		expect(api.joinWaitlist).toHaveBeenLastCalledWith(10, expect.stringContaining('2027-01-11T10:00:00'), expect.stringContaining('2027-01-11T11:00:00'))
		expect(dialogs.showSuccess).toHaveBeenCalledWith('You will get a mail once this time is free')
		expect(dialog.emitted('close')).toHaveLength(1)
	})

	it('offers no waitlist when other rules are broken', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.createReservation.mockRejectedValue(new ApiError('Not allowed', 409, {
			message: 'Not allowed',
			violations: [
				{ code: 'conflict', message: 'Room A is already booked at this time', resourceId: 10, start: null, parameters: {} },
				{ code: 'in_past', message: 'The reservation starts in the past', resourceId: null, start: null, parameters: {} },
			],
		}))
		await open({ slot: SLOT })
		await submit()

		expect(document.body.textContent).toContain('This booking is not possible')
		expect(waitButton()).toBeUndefined()
	})

	it('reports other failures', async () => {
		api.createReservation.mockRejectedValue(new Error('offline'))
		await open({ slot: SLOT })
		await submit()

		expect(document.body.textContent).toContain('Could not save the reservation')
	})

	it('tells when an administrator has to approve the booking', async () => {
		await open({ slot: SLOT, resources: [resource({ requiresApproval: true })] })
		expect(document.body.textContent).toContain('An administrator has to approve this booking')

		wrapper?.unmount()
		await open({ slot: SLOT, resources: [resource({ requiresApproval: true, isAdmin: true })] })
		expect(document.body.textContent).not.toContain('An administrator has to approve this booking')
	})

	it('changes a series within the chosen scope', async () => {
		const series = reservation({ occurrences: 3, recurrence: { type: 'daily', interval: 1, count: 3 } })
		api.updateReservation.mockResolvedValue(series)
		const dialog = await open({ reservation: series })

		expect(document.body.textContent).toContain('Edit reservation')
		expect(input('Title').value).toBe('Board meeting')
		expect(document.body.textContent).toContain('Bob Example')
		const future = [...document.querySelectorAll<HTMLInputElement>('input[type="radio"][name="change-scope"]')].find((radio) => radio.value === 'future')
		future?.click()
		await flushPromises()
		await submit()

		expect(api.updateReservation).toHaveBeenCalledWith(100, 'future', expect.objectContaining({
			title: 'Board meeting',
			recurrence: { type: 'daily', interval: 1, count: 3 },
			participants: ['bob'],
			invitees: ['carol'],
		}))
		expect(dialog.emitted('saved')).toHaveLength(1)
	})

	it('changes single reservations without asking for a scope', async () => {
		api.updateReservation.mockResolvedValue(reservation())
		await open({ reservation: reservation() })

		expect(document.querySelector('input[name="change-scope"]')).toBeNull()
		await submit()
		expect(api.updateReservation).toHaveBeenCalledWith(100, 'this', expect.anything())
	})

	it('can be cancelled', async () => {
		const dialog = await open({ slot: SLOT })
		button('Cancel').click()

		expect(dialog.emitted('close')).toHaveLength(1)
	})

	it('edits time, repetition, participants and guests', async () => {
		api.searchUsers.mockResolvedValue([{ id: 'dave', label: 'Dave Example', subline: 'dave@example.com' }, { id: 'erin', label: 'Erin', subline: '' }])
		api.createReservation.mockResolvedValue(reservation())
		const dialog = await open({ slot: SLOT, resources: [resource(), resource({ id: 11, name: 'Room B' }), resource({ id: 12, name: 'Closed', status: 'unavailable' })] })

		const resources = dialog.findAllComponents(NcSelect)[0]
		expect((resources?.props() as { options?: unknown } | undefined)?.options).toEqual([{ id: 10, label: 'Room A' }, { id: 11, label: 'Room B' }])
		resources?.vm.$emit('update:modelValue', [{ id: 10, label: 'Room A' }, { id: 11, label: 'Room B' }])

		const [start, end] = dialog.findAllComponents(NcDateTimePickerNative)
		// Moving the start keeps the duration of one hour; the end can then be changed on its own.
		start?.vm.$emit('update:modelValue', new Date(2027, 0, 12, 14, 0))
		end?.vm.$emit('update:modelValue', null)
		await flushPromises()
		end?.vm.$emit('update:modelValue', new Date(2027, 0, 12, 16, 30))

		dialog.findAllComponents(NcSelect)[1]?.vm.$emit('update:modelValue', { id: 'weekly', label: 'Weekly' })
		await flushPromises()
		const thursday = [...document.querySelectorAll<HTMLInputElement>('input[type="checkbox"]')].find((box) => box.value === '4')
		thursday?.click()
		const until = [...document.querySelectorAll<HTMLInputElement>('input[type="radio"][name="repeat-end"]')].find((radio) => radio.value === 'until')
		until?.click()
		await flushPromises()
		dialog.findAllComponents(NcDateTimePickerNative).at(-1)?.vm.$emit('update:modelValue', new Date(2027, 1, 23))

		const people = dialog.findComponent(NcSelectUsers)
		people.vm.$emit('search', '  ')
		people.vm.$emit('search', 'da')
		await flushPromises()
		expect(api.searchUsers).toHaveBeenCalledOnce()
		expect(people.props('options')).toEqual([
			{ id: 'dave', user: 'dave', displayName: 'Dave Example', subname: 'dave@example.com' },
			{ id: 'erin', user: 'erin', displayName: 'Erin' },
		])
		people.vm.$emit('update:modelValue', [people.props('options')[0]])
		await flushPromises()
		expect(document.body.textContent).toContain('Dave Example')

		const guest = input('Invite guests by email')
		for (const email of ['a@example.com', 'b@example.com', 'A@example.com']) {
			guest.value = email
			guest.dispatchEvent(new Event('input'))
			guest.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }))
			await flushPromises()
		}
		expect(dialog.findAllComponents(NcChip)).toHaveLength(2)
		dialog.findAllComponents(NcChip)[0]?.vm.$emit('close')
		await submit()

		expect(api.createReservation).toHaveBeenCalledWith(expect.objectContaining({
			resourceIds: [10, 11],
			start: '2027-01-12T14:00:00+01:00',
			end: '2027-01-12T16:30:00+01:00',
			recurrence: { type: 'weekly', interval: 1, weekdays: [1, 4], until: '2027-02-23' },
			participants: ['dave'],
			guests: [{ email: 'b@example.com', name: null }],
		}))
	})

	it('treats a failing user search as no results', async () => {
		api.searchUsers.mockRejectedValue(new Error('offline'))
		const dialog = await open({ slot: SLOT })
		const people = dialog.findComponent(NcSelectUsers)
		people.vm.$emit('search', 'da')
		await flushPromises()

		expect(people.props('options')).toEqual([])
	})

	it('sets reminders and keeps stored lead times that are not offered', async () => {
		api.updateReservation.mockResolvedValue(reservation())
		const dialog = await open({ reservation: reservation({ reminders: { beforeStart: 45, beforeEnd: null } }) })

		const start = dialog.findAllComponents(NcSelect).find((candidate) => (candidate.props() as { inputLabel?: string }).inputLabel === 'Reminder before the start')
		expect((start?.props() as { options?: { id: number | null }[] }).options?.map((option) => option.id)).toEqual([null, 5, 15, 30, 45, 60, 120, 1440])
		const end = dialog.findAllComponents(NcSelect).find((candidate) => (candidate.props() as { inputLabel?: string }).inputLabel === 'Reminder before the end')
		end?.vm.$emit('update:modelValue', { id: 10, label: '10 minutes before' })
		start?.vm.$emit('update:modelValue', undefined)
		await flushPromises()
		await submit()

		expect(api.updateReservation).toHaveBeenCalledWith(100, 'this', expect.objectContaining({ reminders: { beforeStart: null, beforeEnd: 10 } }))
	})
})

/**
 * The button to join the waitlist, if the dialog shows it.
 */
function waitButton(): HTMLButtonElement | undefined {
	return [...document.querySelectorAll('button')].find((button) => button.textContent?.trim() === 'Notify me when it becomes free')
}
