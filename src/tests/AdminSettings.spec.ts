/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'
import type { ScheduleDetails } from '../api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import AccessoryEditor from '../components/admin/AccessoryEditor.vue'
import AdminPicker from '../components/admin/AdminPicker.vue'
import AdminSettings from '../components/admin/AdminSettings.vue'
import AttributeEditor from '../components/admin/AttributeEditor.vue'
import BlackoutEditor from '../components/admin/BlackoutEditor.vue'
import QuotaEditor from '../components/admin/QuotaEditor.vue'
import ResourceEditor from '../components/admin/ResourceEditor.vue'
import ScheduleEditor from '../components/admin/ScheduleEditor.vue'
import { generateSlots } from '../admin/forms.ts'
import { useAdminStore } from '../stores/admin.ts'
import { accessory, attribute, resource, schedule } from './fixtures/data.ts'

const api = vi.hoisted(() => ({
	schedules: vi.fn(),
	schedule: vi.fn(),
	resources: vi.fn(),
	resourceTypes: vi.fn(),
	resourceGroups: vi.fn(),
	settings: vi.fn(),
	admins: vi.fn(),
	areas: vi.fn(),
	setAdmins: vi.fn(),
	updateSettings: vi.fn(),
	deleteSchedule: vi.fn(),
	deleteResource: vi.fn(),
	permissions: vi.fn(),
	searchGroups: vi.fn(),
	blackouts: vi.fn(),
	deleteBlackout: vi.fn(),
	accessories: vi.fn(),
	deleteAccessory: vi.fn(),
	attributes: vi.fn(),
	deleteAttribute: vi.fn(),
	quotas: vi.fn(),
	deleteQuota: vi.fn(),
}))
const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn(), showConfirmation: vi.fn() }))
vi.mock('../api/client.ts', async (importOriginal) => ({ ...(await importOriginal<object>()), api }))
vi.mock('@nextcloud/dialogs', () => dialogs)

const office: ScheduleDetails = { ...schedule, slots: generateSlots(480, 1080, 60) }

let wrapper: VueWrapper | null = null

/**
 * Mount the settings page and wait for its data.
 */
async function mountPage(): Promise<VueWrapper> {
	wrapper = mount(AdminSettings, { attachTo: document.body })
	await flushPromises()
	return wrapper
}

/**
 * @param page the mounted page
 * @param label accessible label of the button
 */
async function clickLabelled(page: VueWrapper, label: string): Promise<void> {
	await page.get(`button[aria-label="${label}"]`).trigger('click')
	await flushPromises()
}

describe('AdminSettings', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		for (const mock of [...Object.values(api), ...Object.values(dialogs)]) {
			mock.mockReset()
		}
		api.schedules.mockResolvedValue([schedule])
		api.schedule.mockResolvedValue(office)
		api.resources.mockResolvedValue([resource(), resource({ id: 11, name: 'Projector', status: 'hidden', requiresApproval: true, color: '#aa0000' })])
		api.resourceTypes.mockResolvedValue([{ id: 1, name: 'Room', description: 'Meeting rooms' }])
		api.resourceGroups.mockResolvedValue([])
		api.settings.mockResolvedValue({ pendingBlocksSlots: true })
		api.admins.mockResolvedValue({ scope: 'app', scopeId: null, groups: ['facility'], users: [{ id: 'alice', displayName: 'Alice' }] })
		api.areas.mockResolvedValue([])
		api.permissions.mockResolvedValue([])
		api.quotas.mockResolvedValue([
			{ id: 7, unit: 'hours', amount: 8, period: 'week', groupId: 'staff', scheduleId: null, resourceId: 10 },
			{ id: 8, unit: 'reservations', amount: 1, period: 'day', groupId: null, scheduleId: 1, resourceId: null },
		])
		api.attributes.mockResolvedValue([
			attribute({ required: true }),
			attribute({ id: 4, entity: 'resource', type: 'select', label: 'Floor', options: ['Ground'], adminOnly: true }),
		])
		api.accessories.mockResolvedValue([
			accessory({ name: 'Beamer', quantity: 2, resources: [{ resourceId: 10, minQuantity: null, maxQuantity: 1 }] }),
			accessory({ id: 8, name: 'Flip chart' }),
		])
		api.blackouts.mockResolvedValue([{ id: 5, title: 'Painting', scheduleId: 1, resourceIds: [10], start: '2027-01-11T08:00:00+00:00', end: '2027-01-11T11:00:00+00:00', recurrence: null, occurrences: 3 }])
	})

	afterEach(() => {
		wrapper?.unmount()
		wrapper = null
	})

	it('shows schedules, resources and the catalog', async () => {
		const page = await mountPage()

		const text = page.text()
		for (const expected of ['Main building', 'Europe/Berlin, 08:00–18:00, 2 resources', 'Room A', 'Projector', 'hidden', 'needs approval', 'Room', 'Meeting rooms', 'No resource groups yet.']) {
			expect(text).toContain(expected)
		}
		expect(page.findComponent(AdminPicker).props('modelValue')).toEqual({ groups: ['facility'], users: [{ id: 'alice', displayName: 'Alice' }] })
		expect(api.schedule).toHaveBeenCalledWith(1)
	})

	it('explains when the user may not administer Interspace', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.settings.mockRejectedValue(new ApiError('Forbidden', 403, { message: 'Forbidden' }))
		const page = await mountPage()

		expect(page.text()).toContain('Only Interspace administrators can change these settings.')
		expect(dialogs.showError).not.toHaveBeenCalled()
	})

	it('reports other loading failures', async () => {
		api.resources.mockRejectedValue(new Error('offline'))
		await mountPage()

		expect(dialogs.showError).toHaveBeenCalledWith('Could not load the Interspace settings')
	})

	it('saves general settings and administrator groups right away', async () => {
		api.updateSettings.mockResolvedValue({ pendingBlocksSlots: false })
		api.setAdmins.mockResolvedValue({ scope: 'app', scopeId: null, groups: ['facility', 'it'], users: [] })
		const page = await mountPage()

		page.findComponent(NcCheckboxRadioSwitch).vm.$emit('update:modelValue', false)
		page.findComponent(AdminPicker).vm.$emit('update:modelValue', { groups: ['facility', 'it'], users: [] })
		await flushPromises()

		expect(api.updateSettings).toHaveBeenCalledWith({ pendingBlocksSlots: false })
		expect(api.setAdmins).toHaveBeenCalledWith('app', null, { groups: ['facility', 'it'], users: [] })
		expect(useAdminStore().appAdmins).toEqual({ groups: ['facility', 'it'], users: [] })
		expect(useAdminStore().isAppAdmin).toBe(true)
		expect(dialogs.showSuccess).toHaveBeenCalledTimes(2)
	})

	it('deletes only after confirmation and reports refusals', async () => {
		const { ApiError } = await import('../api/client.ts')
		const page = await mountPage()

		dialogs.showConfirmation.mockResolvedValueOnce(false)
		await clickLabelled(page, 'Delete Room A')
		expect(api.deleteResource).not.toHaveBeenCalled()

		dialogs.showConfirmation.mockResolvedValueOnce(true)
		api.deleteResource.mockResolvedValue(undefined)
		await clickLabelled(page, 'Delete Room A')
		expect(api.deleteResource).toHaveBeenCalledWith(10)
		expect(page.text()).not.toContain('Room A')

		dialogs.showConfirmation.mockResolvedValueOnce(true)
		api.deleteSchedule.mockRejectedValue(new ApiError('The schedule still has resources', 409, { message: 'The schedule still has resources' }))
		await clickLabelled(page, 'Delete Main building')
		expect(dialogs.showError).toHaveBeenCalledWith('Could not delete Main building')
		expect(page.text()).toContain('Main building')
	})

	it('opens the editors', async () => {
		const page = await mountPage()

		await clickLabelled(page, 'Edit Main building')
		expect(page.findComponent(ScheduleEditor).props('schedule')).toEqual(office)
		page.findComponent(ScheduleEditor).vm.$emit('close')
		await flushPromises()
		expect(page.findComponent(ScheduleEditor).exists()).toBe(false)

		await clickLabelled(page, 'Edit Projector')
		expect(page.findComponent(ResourceEditor).props('resource')).toMatchObject({ id: 11 })
		page.findComponent(ResourceEditor).vm.$emit('close')
		await flushPromises()

		const add = page.findAll('button').find((button) => button.text() === 'Add resource to Main building')
		await add?.trigger('click')
		await flushPromises()
		expect(page.findComponent(ResourceEditor).props('scheduleId')).toBe(1)
	})

	it('lists blackouts and saves or deletes them', async () => {
		api.deleteBlackout.mockResolvedValue(undefined)
		const page = await mountPage()

		expect(page.text()).toContain('Painting')
		expect(page.text()).toContain('Room A')
		expect(page.text()).toContain('and 2 more times')

		await clickLabelled(page, 'Edit Painting')
		const editor = page.findComponent(BlackoutEditor)
		expect(editor.props('blackout')).toMatchObject({ id: 5 })
		editor.vm.$emit('saved', { blackout: { id: 5, title: 'Renamed', scheduleId: 1, resourceIds: [10], start: '2027-01-11T08:00:00+00:00', end: '2027-01-11T11:00:00+00:00', recurrence: null, occurrences: 1 }, cancelled: [{}, {}], kept: [] })
		await flushPromises()
		expect(page.findComponent(BlackoutEditor).exists()).toBe(false)
		expect(dialogs.showSuccess).toHaveBeenCalledWith('Blackout saved, 2 reservations cancelled')
		expect(page.text()).toContain('Renamed')

		const add = page.findAll('button').find((button) => button.text() === 'Add blackout')
		await add?.trigger('click')
		await flushPromises()
		page.findComponent(BlackoutEditor).vm.$emit('saved', { blackout: { id: 6, title: 'Holiday', scheduleId: 1, resourceIds: [10], start: '2027-01-01T08:00:00+00:00', end: '2027-01-01T18:00:00+00:00', recurrence: null, occurrences: 1 }, cancelled: [], kept: [] })
		await flushPromises()
		expect(dialogs.showSuccess).toHaveBeenLastCalledWith('Blackout saved')
		expect(page.text().indexOf('Holiday')).toBeLessThan(page.text().indexOf('Renamed'))

		dialogs.showConfirmation.mockResolvedValueOnce(true)
		await clickLabelled(page, 'Delete Holiday')
		expect(api.deleteBlackout).toHaveBeenCalledWith(6)
		expect(page.text()).not.toContain('Holiday')
	})

	it('lists accessories and edits or deletes them', async () => {
		api.deleteAccessory.mockResolvedValue(undefined)
		const page = await mountPage()

		expect(page.text()).toContain('Beamer')
		expect(page.text()).toContain('2 in stock, only with Room A')
		expect(page.text()).toContain('unlimited, with every resource')

		await clickLabelled(page, 'Edit Beamer')
		expect(page.findComponent(AccessoryEditor).props('accessory')).toMatchObject({ id: 7 })
		page.findComponent(AccessoryEditor).vm.$emit('close')
		await flushPromises()
		expect(page.findComponent(AccessoryEditor).exists()).toBe(false)

		await page.findAll('button').find((button) => button.text() === 'Add accessory')?.trigger('click')
		await flushPromises()
		expect(page.findComponent(AccessoryEditor).props('accessory')).toBeUndefined()

		dialogs.showConfirmation.mockResolvedValueOnce(true)
		await clickLabelled(page, 'Delete Flip chart')
		expect(api.deleteAccessory).toHaveBeenCalledWith(8)
		expect(page.text()).not.toContain('Flip chart')
	})

	it('lists custom fields per entity and opens their editor', async () => {
		api.deleteAttribute.mockResolvedValue(undefined)
		const page = await mountPage()

		expect(page.text()).toContain('Custom fields')
		expect(page.text()).toContain('Single line of text, required')
		expect(page.text()).toContain('Selection list, only administrators')
		expect(page.text()).toContain('No fields yet.')

		await clickLabelled(page, 'Edit Floor')
		expect(page.findComponent(AttributeEditor).props('attribute')).toMatchObject({ id: 4 })
		page.findComponent(AttributeEditor).vm.$emit('close')
		await flushPromises()

		await page.findAll('button').find((button) => button.text() === 'Add field for Resource types')?.trigger('click')
		await flushPromises()
		expect(page.findComponent(AttributeEditor).props('entity')).toBe('resource_type')

		dialogs.showConfirmation.mockResolvedValueOnce(true)
		await clickLabelled(page, 'Delete Cost center')
		expect(api.deleteAttribute).toHaveBeenCalledWith(3)
		expect(page.text()).not.toContain('Cost center')
	})

	it('lists quotas in words and deletes them', async () => {
		api.deleteQuota.mockResolvedValue(undefined)
		const page = await mountPage()

		expect(page.text()).toContain('8 hours per week')
		expect(page.text()).toContain('group staff, Room A')
		expect(page.text()).toContain('1 reservation per day')
		expect(page.text()).toContain('everybody, Main building')
		await clickLabelled(page, 'Edit 8 hours per week')
		expect(page.findComponent(QuotaEditor).props('quota')).toMatchObject({ id: 7 })
		page.findComponent(QuotaEditor).vm.$emit('close')
		await flushPromises()

		dialogs.showConfirmation.mockResolvedValueOnce(true)
		await clickLabelled(page, 'Delete 1 reservation per day')
		expect(api.deleteQuota).toHaveBeenCalledWith(8)
		expect(page.text()).not.toContain('1 reservation per day')
	})
})
