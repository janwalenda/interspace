/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'
import type { Blackout, BlackoutConflict, ScheduleDetails } from '../api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import BlackoutEditor from '../components/admin/BlackoutEditor.vue'
import { generateSlots } from '../admin/forms.ts'
import { useAdminStore } from '../stores/admin.ts'
import { resource, schedule } from './fixtures/data.ts'

const api = vi.hoisted(() => ({ blackoutConflicts: vi.fn(), createBlackout: vi.fn(), updateBlackout: vi.fn() }))
vi.mock('../api/client.ts', async (importOriginal) => ({ ...(await importOriginal<object>()), api }))

const office: ScheduleDetails = { ...schedule, slots: generateSlots(480, 1080, 60) }
const annex: ScheduleDetails = { ...office, id: 2, name: 'Side building', timezone: 'America/New_York' }
const conflict: BlackoutConflict = { reservationId: 100, seriesId: 50, title: 'Board meeting', owner: 'alice', start: '2027-01-11T09:00:00+00:00', end: '2027-01-11T10:00:00+00:00', resourceIds: [10] }
const existing: Blackout = { id: 5, title: 'Painting', scheduleId: 1, resourceIds: [10], start: '2027-01-11T08:00:00+00:00', end: '2027-01-11T11:00:00+00:00', recurrence: { type: 'daily', interval: 1, count: 3 }, occurrences: 3 }

let wrapper: VueWrapper | null = null

/**
 * @param props props of the editor
 */
async function open(props: Record<string, unknown> = {}): Promise<VueWrapper> {
	wrapper = mount(BlackoutEditor, { attachTo: document.body, props })
	await flushPromises()
	return wrapper
}

/**
 * Submit the open dialog.
 */
async function submit(): Promise<void> {
	document.querySelector('form')?.dispatchEvent(new Event('submit', { cancelable: true }))
	await flushPromises()
}

/**
 * @param editor the mounted editor
 * @param label label of the select
 */
function select(editor: VueWrapper, label: string) {
	const found = editor.findAllComponents(NcSelect).find((candidate) => (candidate.props() as { inputLabel?: string }).inputLabel === label)
	if (!found) {
		throw new Error(`No select ${label}`)
	}
	return found
}

describe('BlackoutEditor', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		for (const mock of Object.values(api)) {
			mock.mockReset()
		}
		const admin = useAdminStore()
		admin.schedules = [office, annex]
		admin.resources = [resource({ isAdmin: true }), resource({ id: 11, name: 'Lab', isAdmin: false }), resource({ id: 12, scheduleId: 2, name: 'Annex room', isAdmin: true })]
	})

	afterEach(() => {
		wrapper?.unmount()
		wrapper = null
	})

	it('shows the covered reservations before saving with the chosen handling', async () => {
		api.blackoutConflicts.mockResolvedValue([conflict])
		api.createBlackout.mockResolvedValue({ blackout: existing, cancelled: [conflict], kept: [] })
		const editor = await open()

		expect((select(editor, 'Resources').props() as { options?: unknown[] }).options).toEqual([{ id: 10, label: 'Room A' }])
		editor.findAllComponents(NcTextField)[0]?.vm.$emit('update:modelValue', ' Maintenance ')
		select(editor, 'Resources').vm.$emit('update:modelValue', [{ id: 10, label: 'Room A' }])
		const [start, end] = editor.findAllComponents(NcDateTimePickerNative)
		start?.vm.$emit('update:modelValue', new Date(2027, 0, 11, 9, 0))
		end?.vm.$emit('update:modelValue', new Date(2027, 0, 11, 12, 0))
		await flushPromises()
		await submit()

		const input = { resourceIds: [10], title: 'Maintenance', start: '2027-01-11T09:00:00+01:00', end: '2027-01-11T12:00:00+01:00', recurrence: null }
		expect(api.blackoutConflicts).toHaveBeenCalledWith(input)
		expect(api.createBlackout).not.toHaveBeenCalled()
		expect(document.body.textContent).toContain('Existing reservations in this time')
		expect(document.body.textContent).toContain('Board meeting')

		const cancel = [...document.querySelectorAll<HTMLInputElement>('input[name="blackout-conflicts"]')].find((radio) => radio.value === 'cancel')
		cancel?.click()
		await flushPromises()
		await submit()

		expect(api.createBlackout).toHaveBeenCalledWith(input, 'cancel')
		expect(editor.emitted('saved')).toEqual([[{ blackout: existing, cancelled: [conflict], kept: [] }]])
	})

	it('saves directly when nothing is covered and checks again after changes', async () => {
		api.blackoutConflicts.mockResolvedValue([])
		api.updateBlackout.mockResolvedValue({ blackout: existing, cancelled: [], kept: [] })
		const editor = await open({ blackout: existing })

		expect(editor.findAllComponents(NcTextField)[0]?.props('modelValue')).toBe('Painting')
		await submit()

		expect(api.updateBlackout).toHaveBeenCalledWith(5, {
			resourceIds: [10],
			title: 'Painting',
			start: '2027-01-11T09:00:00+01:00',
			end: '2027-01-11T12:00:00+01:00',
			recurrence: { type: 'daily', interval: 1, count: 3 },
		}, 'keep')
		expect(editor.emitted('saved')).toHaveLength(1)
	})

	it('switching the schedule clears the resources and uses its time zone', async () => {
		api.blackoutConflicts.mockResolvedValue([])
		api.createBlackout.mockResolvedValue({ blackout: existing, cancelled: [], kept: [] })
		const editor = await open()

		select(editor, 'Schedule').vm.$emit('update:modelValue', { id: 2, label: 'Side building' })
		await flushPromises()
		expect((select(editor, 'Resources').props() as { options?: unknown[] }).options).toEqual([{ id: 12, label: 'Annex room' }])
		expect(document.body.textContent).toContain('Times are in America/New_York')
	})

	it('shows field errors and failures', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.blackoutConflicts.mockRejectedValueOnce(new ApiError('Invalid', 400, { message: 'Invalid', errors: [{ field: 'title', code: 'required', message: 'x' }] }))
		api.blackoutConflicts.mockRejectedValueOnce(new ApiError('Forbidden', 403, { message: 'Forbidden' }))
		const editor = await open()

		await submit()
		expect(editor.findAllComponents(NcTextField)[0]?.props('helperText')).toBe('This field is required')
		await submit()
		expect(document.body.textContent).toContain('You are not allowed to do this')

		const close = [...document.querySelectorAll('button')].find((button) => button.textContent?.trim() === 'Cancel')
		close?.click()
		expect(editor.emitted('close')).toHaveLength(1)
	})
})
