/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'
import type { WaitlistEntry } from '../api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import WaitlistDialog from '../components/WaitlistDialog.vue'
import { resource, schedule } from './fixtures/data.ts'

const api = vi.hoisted(() => ({ waitlist: vi.fn(), leaveWaitlist: vi.fn() }))
const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('../api/client.ts', async (importOriginal) => ({ ...(await importOriginal<object>()), api }))
vi.mock('@nextcloud/dialogs', () => dialogs)

const ENTRY: WaitlistEntry = { id: 5, resourceId: 10, start: '2027-01-11T09:00:00+00:00', end: '2027-01-11T10:00:00+00:00', createdAt: '2027-01-01T09:00:00+00:00' }

let wrapper: VueWrapper | null = null

/**
 * Mount the dialog into the document, where NcDialog renders.
 */
async function open(): Promise<VueWrapper> {
	wrapper = mount(WaitlistDialog, { attachTo: document.body, props: { resources: [resource()], schedules: [schedule] } })
	await flushPromises()
	return wrapper
}

describe('WaitlistDialog', () => {
	beforeEach(() => {
		for (const mock of [api.waitlist, api.leaveWaitlist, dialogs.showError]) {
			mock.mockReset()
		}
	})

	afterEach(() => {
		wrapper?.unmount()
		wrapper = null
	})

	it('lists the times the user waits for and removes them', async () => {
		api.waitlist.mockResolvedValue([ENTRY, { ...ENTRY, id: 6, resourceId: 99 }])
		api.leaveWaitlist.mockRejectedValueOnce(new Error('offline')).mockResolvedValue(undefined)
		await open()

		expect(document.body.textContent).toContain('Room A')
		expect(document.body.textContent).toContain('The resource')
		const remove = () => document.querySelector<HTMLButtonElement>('button[aria-label="Stop waiting"]')
		remove()?.click()
		await flushPromises()
		expect(dialogs.showError).toHaveBeenCalledWith('Could not leave the waitlist')

		remove()?.click()
		await flushPromises()
		expect(api.leaveWaitlist).toHaveBeenLastCalledWith(5)
		expect(document.querySelectorAll('button[aria-label="Stop waiting"]')).toHaveLength(1)
	})

	it('says when the user waits for nothing and reports loading errors', async () => {
		api.waitlist.mockResolvedValueOnce([])
		await open()
		expect(document.body.textContent).toContain('You are not waiting for any time.')
		wrapper?.unmount()

		api.waitlist.mockRejectedValueOnce(new Error('offline'))
		await open()
		expect(dialogs.showError).toHaveBeenCalledWith('Could not load the waitlist')
	})
})
