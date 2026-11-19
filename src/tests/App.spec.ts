/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import App from '../App.vue'
import { hourlySlots, resource, schedule } from './fixtures/data.ts'

const api = vi.hoisted(() => ({
	me: vi.fn(),
	schedules: vi.fn(),
	resources: vi.fn(),
	slots: vi.fn(),
	occupancy: vi.fn(),
}))
const dialogs = vi.hoisted(() => ({ showError: vi.fn() }))
vi.mock('../api/client.ts', () => ({ api }))
vi.mock('@nextcloud/dialogs', () => dialogs)

let wrapper: VueWrapper | null = null

/**
 * Mount the app into the document, as Nextcloud's layout components expect.
 */
async function mountApp(): Promise<VueWrapper> {
	wrapper = mount(App, { attachTo: document.body })
	await flushPromises()
	return wrapper
}

describe('App', () => {
	afterEach(() => {
		wrapper?.unmount()
		wrapper = null
	})

	beforeEach(() => {
		// Desktop width: below 1024 px Nextcloud collapses the navigation behind a focus trap.
		window.innerWidth = 1280
		const pinia = createPinia()
		setActivePinia(pinia)
		api.me.mockResolvedValue({ userId: 'alice', isAppAdmin: false })
		api.slots.mockResolvedValue(hourlySlots('2027-01-11', [10]))
		api.occupancy.mockResolvedValue([])
		dialogs.showError.mockReset()
	})

	it('lists schedules and shows the first one', async () => {
		api.schedules.mockResolvedValue([schedule, { ...schedule, id: 2, name: 'Annex' }])
		api.resources.mockResolvedValue([resource(), resource({ id: 11, scheduleId: 2, name: 'Lab' })])

		const wrapper = await mountApp()

		expect(wrapper.text()).toContain('Main building')
		expect(wrapper.text()).toContain('Annex')
		expect(wrapper.find('.schedule-view__title').text()).toBe('Main building')
		expect(wrapper.text()).toContain('Room A')
		expect(wrapper.text()).not.toContain('Lab')
	})

	it('explains an empty installation depending on the role', async () => {
		api.schedules.mockResolvedValue([])
		api.resources.mockResolvedValue([])

		const wrapper = await mountApp()

		expect(wrapper.text()).toContain('No schedules yet')
		expect(wrapper.text()).toContain('An administrator has not set up any schedules yet.')
	})

	it('reports when Interspace cannot be loaded', async () => {
		api.schedules.mockRejectedValue(new Error('offline'))
		api.resources.mockResolvedValue([])

		await mountApp()

		expect(dialogs.showError).toHaveBeenCalledWith('Could not load Interspace')
	})
})
