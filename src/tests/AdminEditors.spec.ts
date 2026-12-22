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
import NcColorPicker from '@nextcloud/vue/components/NcColorPicker'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AdminPicker from '../components/admin/AdminPicker.vue'
import CatalogList from '../components/admin/CatalogList.vue'
import GroupPicker from '../components/admin/GroupPicker.vue'
import PermissionEditor from '../components/admin/PermissionEditor.vue'
import QuotaEditor from '../components/admin/QuotaEditor.vue'
import ResourceEditor from '../components/admin/ResourceEditor.vue'
import ScheduleEditor from '../components/admin/ScheduleEditor.vue'
import { generateSlots, newResource } from '../admin/forms.ts'
import { useAdminStore } from '../stores/admin.ts'
import { resource, schedule } from './fixtures/data.ts'

const api = vi.hoisted(() => ({
	createSchedule: vi.fn(),
	updateSchedule: vi.fn(),
	createResource: vi.fn(),
	updateResource: vi.fn(),
	permissions: vi.fn(),
	setPermissions: vi.fn(),
	admins: vi.fn(),
	setAdmins: vi.fn(),
	searchUsers: vi.fn(),
	searchGroups: vi.fn(),
	createResourceType: vi.fn(),
	updateResourceType: vi.fn(),
	deleteResourceType: vi.fn(),
	createResourceGroup: vi.fn(),
	updateResourceGroup: vi.fn(),
	deleteResourceGroup: vi.fn(),
	createQuota: vi.fn(),
	updateQuota: vi.fn(),
}))
const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn(), showConfirmation: vi.fn() }))
vi.mock('../api/client.ts', async (importOriginal) => ({ ...(await importOriginal<object>()), api }))
vi.mock('@nextcloud/dialogs', () => dialogs)

const office: ScheduleDetails = { ...schedule, slots: generateSlots(480, 600, 60) }

let wrapper: VueWrapper | null = null

/**
 * Mount a component into the document, where NcDialog renders.
 *
 * @param component the component
 * @param props its props
 */
async function open(component: Parameters<typeof mount>[0], props: Record<string, unknown> = {}): Promise<VueWrapper> {
	wrapper = mount(component, { attachTo: document.body, props })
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
 * @param text visible text of a button anywhere in the document
 */
function buttonNamed(text: string): HTMLButtonElement {
	const found = [...document.querySelectorAll('button')].find((button) => button.textContent?.trim() === text)
	if (!found) {
		throw new Error(`No button ${text}`)
	}
	return found
}

/**
 * @param editor the mounted editor
 * @param label visible label of the text field
 */
function field(editor: VueWrapper, label: string) {
	const found = editor.findAllComponents(NcTextField).find((candidate) => candidate.props('label') === label)
	if (!found) {
		throw new Error(`No field ${label}`)
	}
	return found
}

/**
 * @param editor the mounted editor
 * @param label visible label of the select
 */
function select(editor: VueWrapper, label: string) {
	const found = editor.findAllComponents(NcSelect).find((candidate) => (candidate.props() as { inputLabel?: string }).inputLabel === label)
	if (!found) {
		throw new Error(`No select ${label}`)
	}
	return found
}

beforeEach(() => {
	setActivePinia(createPinia())
	for (const mock of [...Object.values(api), ...Object.values(dialogs)]) {
		mock.mockReset()
	}
	api.admins.mockResolvedValue({ scope: 'schedule', scopeId: 1, groups: ['planners'], users: [{ id: 'alice', displayName: 'Alice' }] })
	api.permissions.mockResolvedValue([{ type: 'group', id: 'staff', level: 'book' }])
	api.setAdmins.mockImplementation((scope: string, scopeId: number, admins: { groups: string[], users: unknown[] }) => Promise.resolve({ scope, scopeId, ...admins }))
	api.setPermissions.mockImplementation((_id: number, permissions: unknown) => Promise.resolve(permissions))
})

afterEach(() => {
	wrapper?.unmount()
	wrapper = null
})

describe('ScheduleEditor', () => {
	it('creates a schedule with generated slots', async () => {
		api.createSchedule.mockImplementation((input) => Promise.resolve({ ...input, id: 7 }))
		const editor = await open(ScheduleEditor)

		expect(api.admins).not.toHaveBeenCalled()
		field(editor, 'Name').vm.$emit('update:modelValue', ' Annex ')
		const [from, until] = editor.findAllComponents(NcDateTimePickerNative)
		from?.vm.$emit('update:modelValue', new Date(2000, 0, 1, 9, 0))
		until?.vm.$emit('update:modelValue', new Date(2000, 0, 1, 0, 0))
		field(editor, 'Slot length (minutes)').vm.$emit('update:modelValue', 120)
		await flushPromises()
		buttonNamed('Create slots').click()
		await flushPromises()

		// 09:00 until midnight (24:00) in two-hour slots: seven slots, the hour left over is dropped.
		expect(document.querySelectorAll('tbody tr')).toHaveLength(7)
		await submit()

		expect(api.createSchedule).toHaveBeenCalledWith(expect.objectContaining({ name: 'Annex', description: null, daysVisible: 7 }))
		const slots = api.createSchedule.mock.calls[0]?.[0].slots
		expect(slots[0]).toMatchObject({ startMinute: 540, endMinute: 660 })
		expect(slots.at(-1)).toMatchObject({ startMinute: 1260, endMinute: 1380 })
		expect(api.setAdmins).not.toHaveBeenCalled()
		expect(useAdminStore().schedules).toHaveLength(1)
		expect(editor.emitted('close')).toHaveLength(1)
	})

	it('edits slots and administrators of an existing schedule', async () => {
		api.updateSchedule.mockImplementation((id, input) => Promise.resolve({ ...input, id }))
		const editor = await open(ScheduleEditor, { schedule: office })

		expect(editor.findComponent(AdminPicker).props('modelValue')).toEqual({ groups: ['planners'], users: [{ id: 'alice', displayName: 'Alice' }] })
		expect(document.querySelectorAll('tbody tr')).toHaveLength(2)
		// Make the first slot a Monday lunch break from 08:15 to 09:00.
		select(editor, 'Day of slot 1').vm.$emit('update:modelValue', { id: 1, label: 'Monday' })
		const pickers = editor.findAllComponents(NcDateTimePickerNative)
		pickers.find((picker) => picker.props('label') === 'Start of slot 1')?.vm.$emit('update:modelValue', new Date(2000, 0, 1, 8, 15))
		pickers.find((picker) => picker.props('label') === 'End of slot 1')?.vm.$emit('update:modelValue', null)
		field(editor, 'Label of slot 1').vm.$emit('update:modelValue', 'Lunch')
		field(editor, 'Label of slot 2').vm.$emit('update:modelValue', ' ')
		const switches = editor.findAllComponents(NcCheckboxRadioSwitch)
		switches[0]?.vm.$emit('update:modelValue', false)
		document.querySelector<HTMLButtonElement>('button[aria-label="Remove slot 2"]')?.click()
		await flushPromises()
		buttonNamed('Add slot').click()
		editor.findComponent(AdminPicker).vm.$emit('update:modelValue', { groups: [], users: [] })
		await flushPromises()
		await submit()

		expect(api.updateSchedule).toHaveBeenCalledWith(1, expect.objectContaining({
			slots: [
				{ weekday: null, startMinute: 540, endMinute: 600, bookable: true, label: null },
				{ weekday: 1, startMinute: 495, endMinute: 540, bookable: false, label: 'Lunch' },
			],
		}))
		expect(api.setAdmins).toHaveBeenCalledWith('schedule', 1, { groups: [], users: [] })
	})

	it('shows field errors and other failures', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.createSchedule.mockRejectedValueOnce(new ApiError('Invalid', 400, { message: 'Invalid', errors: [{ field: 'slots.1.endMinute', code: 'overlapping_slots', message: 'Slots must not overlap' }] }))
		api.createSchedule.mockRejectedValueOnce(new Error('offline'))
		await open(ScheduleEditor)

		await submit()
		expect(document.body.textContent).toContain('Time slots must not overlap')
		await submit()
		expect(document.body.textContent).toContain('Could not save the schedule')
	})
})

describe('ResourceEditor', () => {
	beforeEach(() => {
		const admin = useAdminStore()
		admin.schedules = [office, { ...office, id: 2, name: 'Annex' }]
		admin.types = [{ id: 1, name: 'Room', description: null, attributes: {} }]
		admin.groups = [{ id: 4, name: 'Ground floor', parentId: null }]
	})

	it('creates a resource with rules and access', async () => {
		api.createResource.mockImplementation((input) => Promise.resolve({ ...input, id: 20, access: 'book', isAdmin: true }))
		api.searchUsers.mockResolvedValue([{ id: 'dave', label: 'Dave', subline: '' }])
		api.searchGroups.mockResolvedValue([{ id: 'staff', label: 'Staff', subline: '' }])
		const editor = await open(ResourceEditor, { scheduleId: 2 })

		expect(api.permissions).not.toHaveBeenCalled()
		field(editor, 'Name').vm.$emit('update:modelValue', 'Lab')
		select(editor, 'Type').vm.$emit('update:modelValue', { id: 1, label: 'Room' })
		select(editor, 'Group').vm.$emit('update:modelValue', { id: 4, label: 'Ground floor' })
		field(editor, 'Location').vm.$emit('update:modelValue', 'Building B')
		field(editor, 'Minimum duration (minutes)').vm.$emit('update:modelValue', '30')
		field(editor, 'Maximum duration (minutes)').vm.$emit('update:modelValue', '')
		editor.findComponent(NcColorPicker).vm.$emit('update:modelValue', '#00aa00')
		select(editor, 'Status').vm.$emit('update:modelValue', { id: 'unavailable', label: 'Unavailable' })
		await flushPromises()
		field(editor, 'Reason, shown to users').vm.$emit('update:modelValue', 'Renovation')
		editor.findAllComponents(NcCheckboxRadioSwitch)[0]?.vm.$emit('update:modelValue', true)

		const people = editor.findComponent(PermissionEditor)
		const add = people.findAllComponents(NcSelect).at(-1)
		add?.vm.$emit('search', 'st')
		await flushPromises()
		expect((add?.props() as { options?: unknown[] }).options).toHaveLength(2)
		add?.vm.$emit('update:modelValue', { key: 'group:staff', type: 'group', id: 'staff', label: 'Staff' })
		await flushPromises()
		editor.findComponent(AdminPicker).vm.$emit('update:modelValue', { groups: ['facility'], users: [] })
		await submit()

		expect(api.createResource).toHaveBeenCalledWith({
			...newResource(2),
			name: 'Lab',
			typeId: 1,
			groupId: 4,
			location: 'Building B',
			minDuration: 30,
			color: '#00aa00',
			status: 'unavailable',
			statusReason: 'Renovation',
			requiresApproval: true,
		})
		expect(api.setPermissions).toHaveBeenCalledWith(20, [{ type: 'group', id: 'staff', level: 'book' }])
		expect(api.setAdmins).toHaveBeenCalledWith('resource', 20, { groups: ['facility'], users: [] })
		expect(editor.emitted('close')).toHaveLength(1)
	})

	it('loads and saves the access of an existing resource', async () => {
		api.admins.mockResolvedValue({ scope: 'resource', scopeId: 10, groups: ['facility'], users: [] })
		api.updateResource.mockImplementation((id, input) => Promise.resolve({ ...input, id, access: 'book', isAdmin: true }))
		const editor = await open(ResourceEditor, { resource: resource() })

		expect(api.permissions).toHaveBeenCalledWith(10)
		expect(document.body.textContent).toContain('staff')
		const people = editor.findComponent(PermissionEditor)
		people.findAllComponents(NcSelect)[0]?.vm.$emit('update:modelValue', { id: 'view', label: 'May view' })
		await flushPromises()
		await submit()
		expect(api.setPermissions).toHaveBeenCalledWith(10, [{ type: 'group', id: 'staff', level: 'view' }])

		document.querySelector<HTMLButtonElement>('button[aria-label="Remove staff"]')?.click()
		await flushPromises()
		expect(document.body.textContent).toContain('Everybody may book this resource.')
	})

	it('shows field errors and loading failures', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.permissions.mockRejectedValue(new Error('offline'))
		api.updateResource.mockRejectedValue(new ApiError('Invalid', 400, { message: 'Invalid', errors: [{ field: 'maxDuration', code: 'min_greater_than_max', message: 'The maximum duration must not be shorter' }] }))
		const editor = await open(ResourceEditor, { resource: resource() })

		expect(document.body.textContent).toContain('Could not load who may use this resource')
		await submit()
		expect(field(editor, 'Maximum duration (minutes)').props('helperText')).toBe('The maximum must not be smaller than the minimum')
	})
})

describe('CatalogList', () => {
	it('adds, renames and deletes resource types', async () => {
		const admin = useAdminStore()
		api.createResourceType.mockResolvedValue({ id: 2, name: 'Vehicle', description: null, attributes: {} })
		api.updateResourceType.mockResolvedValue({ id: 2, name: 'Car', description: 'Pool cars', attributes: {} })
		api.deleteResourceType.mockResolvedValue(undefined)
		const list = await open(CatalogList, { kind: 'type' })
		expect(list.text()).toContain('No resource types yet.')

		await list.findAll('button').find((button) => button.text() === 'Add type')?.trigger('click')
		await flushPromises()
		field(list, 'Name').vm.$emit('update:modelValue', ' Vehicle ')
		await submit()
		expect(api.createResourceType).toHaveBeenCalledWith('Vehicle', null, {})

		await list.get('button[aria-label="Edit Vehicle"]').trigger('click')
		await flushPromises()
		field(list, 'Name').vm.$emit('update:modelValue', 'Car')
		field(list, 'Description').vm.$emit('update:modelValue', 'Pool cars')
		await submit()
		expect(api.updateResourceType).toHaveBeenCalledWith(2, 'Car', 'Pool cars', {})
		expect(list.text()).toContain('Pool cars')

		dialogs.showConfirmation.mockResolvedValue(true)
		await list.get('button[aria-label="Delete Car"]').trigger('click')
		await flushPromises()
		expect(api.deleteResourceType).toHaveBeenCalledWith(2)
		expect(admin.types).toEqual([])
	})

	it('nests resource groups and reports errors', async () => {
		const { ApiError } = await import('../api/client.ts')
		useAdminStore().groups = [{ id: 1, name: 'Building', parentId: null }, { id: 2, name: 'Floor 1', parentId: 1 }]
		api.updateResourceGroup.mockRejectedValue(new ApiError('Invalid', 400, { message: 'Invalid', errors: [{ field: 'parentId', code: 'cycle', message: 'A group cannot be inside its own subgroup' }] }))
		api.deleteResourceGroup.mockRejectedValue(new ApiError('In use', 409, { message: 'In use' }))
		const list = await open(CatalogList, { kind: 'group' })

		expect(list.text()).toContain('Floor 1')
		expect(list.text()).toContain('Building')
		await list.get('button[aria-label="Edit Building"]').trigger('click')
		await flushPromises()
		const parent = select(list, 'Parent group')
		expect((parent.props() as { options?: unknown[] }).options).toEqual([{ id: 2, label: 'Floor 1' }])
		parent.vm.$emit('update:modelValue', { id: 2, label: 'Floor 1' })
		await submit()
		expect(api.updateResourceGroup).toHaveBeenCalledWith(1, 'Building', 2)
		expect(document.body.textContent).toContain('A group cannot be placed inside itself or one of its subgroups')

		dialogs.showConfirmation.mockResolvedValue(true)
		await list.get('button[aria-label="Delete Floor 1"]').trigger('click')
		await flushPromises()
		expect(dialogs.showError).toHaveBeenCalledWith('Could not delete Floor 1')
	})
})

describe('GroupPicker', () => {
	it('searches Nextcloud groups and keeps their names', async () => {
		api.searchGroups.mockResolvedValueOnce([{ id: 'it', label: 'IT department', subline: '' }]).mockRejectedValueOnce(new Error('offline'))
		const picker = await open(GroupPicker, { label: 'Admins', modelValue: ['facility'] })
		const search = picker.findComponent(NcSelect)

		search.vm.$emit('search', ' ')
		search.vm.$emit('search', 'it')
		await flushPromises()
		expect(api.searchGroups).toHaveBeenCalledOnce()
		expect((search.props() as { options?: unknown[] }).options).toEqual([{ id: 'it', label: 'IT department' }])

		search.vm.$emit('update:modelValue', [{ id: 'facility', label: 'facility' }, { id: 'it', label: 'IT department' }])
		expect(picker.emitted('update:modelValue')).toEqual([[['facility', 'it']]])
		await picker.setProps({ modelValue: ['facility', 'it'] })
		expect((search.props() as { modelValue?: unknown }).modelValue).toEqual([{ id: 'facility', label: 'facility' }, { id: 'it', label: 'IT department' }])

		search.vm.$emit('search', 'x')
		await flushPromises()
		expect((search.props() as { options?: unknown[] }).options).toEqual([])
	})
})

describe('QuotaEditor', () => {
	beforeEach(() => {
		const admin = useAdminStore()
		admin.schedules = [office]
		admin.resources = [resource()]
	})

	it('creates a quota for one group and resource', async () => {
		api.createQuota.mockImplementation((input) => Promise.resolve({ ...input, id: 7 }))
		const editor = await open(QuotaEditor)

		field(editor, 'At most').vm.$emit('update:modelValue', '2')
		select(editor, 'Unit').vm.$emit('update:modelValue', { id: 'reservations', label: 'Reservations' })
		select(editor, 'Period').vm.$emit('update:modelValue', { id: 'month', label: 'Per month' })
		select(editor, 'Counts bookings of').vm.$emit('update:modelValue', { id: 'resource:10', label: 'Room A (Main building)' })
		editor.findComponent(GroupPicker).vm.$emit('update:modelValue', ['staff', 'interns'])
		await flushPromises()
		await submit()

		expect(api.createQuota).toHaveBeenCalledWith({ unit: 'reservations', amount: 2, period: 'month', groupId: 'interns', scheduleId: null, resourceId: 10 })
		expect(useAdminStore().quotas).toHaveLength(1)
		expect(editor.emitted('close')).toHaveLength(1)
	})

	it('changes quotas and shows errors', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.updateQuota.mockRejectedValueOnce(new ApiError('Invalid', 400, { message: 'Invalid', errors: [{ field: 'groupId', code: 'unknown_reference', message: 'x' }] }))
		api.updateQuota.mockRejectedValueOnce(new Error('offline'))
		const editor = await open(QuotaEditor, { quota: { id: 7, unit: 'hours', amount: 8, period: 'week', groupId: 'gone', scheduleId: 1, resourceId: null } })

		select(editor, 'Unit').vm.$emit('update:modelValue', undefined)
		await submit()
		expect(document.body.textContent).toContain('This entry does not exist anymore')
		await submit()
		expect(document.body.textContent).toContain('Could not save the quota')
		expect(api.updateQuota).toHaveBeenCalledWith(7, { unit: 'hours', amount: 8, period: 'week', groupId: 'gone', scheduleId: 1, resourceId: null })
	})
})
