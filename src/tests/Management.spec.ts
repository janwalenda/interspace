/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'
import type { Area, Me, ScheduleDetails } from '../api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AdminPicker from '../components/admin/AdminPicker.vue'
import AreaEditor from '../components/admin/AreaEditor.vue'
import ManagementView from '../components/admin/ManagementView.vue'
import ResourceEditor from '../components/admin/ResourceEditor.vue'
import ScheduleEditor from '../components/admin/ScheduleEditor.vue'
import { areaRows, descendantIds } from '../admin/areas.ts'
import { generateSlots } from '../admin/forms.ts'
import { useAdminStore } from '../stores/admin.ts'
import { resource, schedule } from './fixtures/data.ts'

const api = vi.hoisted(() => ({
	me: vi.fn(),
	schedules: vi.fn(),
	schedule: vi.fn(),
	resources: vi.fn(),
	resourceTypes: vi.fn(),
	resourceGroups: vi.fn(),
	accessories: vi.fn(),
	attributes: vi.fn(),
	areas: vi.fn(),
	createArea: vi.fn(),
	updateArea: vi.fn(),
	deleteArea: vi.fn(),
	deleteSchedule: vi.fn(),
	createSchedule: vi.fn(),
	admins: vi.fn(),
	setAdmins: vi.fn(),
	searchUsers: vi.fn(),
	searchGroups: vi.fn(),
	permissions: vi.fn(),
}))
const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn(), showConfirmation: vi.fn() }))
vi.mock('../api/client.ts', async (importOriginal) => ({ ...(await importOriginal<object>()), api }))
vi.mock('@nextcloud/dialogs', () => dialogs)

/**
 * @param overrides fields to change
 */
function area(overrides: Partial<Area> = {}): Area {
	return { id: 1, parentId: null, name: 'State', description: null, sortOrder: 0, canEdit: true, canDelete: false, ...overrides }
}

/**
 * @param overrides fields to change
 */
function me(overrides: Partial<Me> = {}): Me {
	return { userId: 'district', isAppAdmin: false, canManage: true, areas: [1, 2], schedules: [1], resources: [], ...overrides }
}

const state = area()
const district = area({ id: 2, parentId: 1, name: 'District', description: 'North', canDelete: true })
const office: ScheduleDetails = { ...schedule, areaId: 2, name: 'District office', slots: generateSlots(480, 600, 60) }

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
 * @param label accessible name of a button anywhere in the document
 */
function button(label: string): HTMLButtonElement {
	const found = document.querySelector<HTMLButtonElement>(`button[aria-label="${label}"]`)
		?? [...document.querySelectorAll('button')].find((candidate) => candidate.textContent?.trim() === label)
	if (!found) {
		throw new Error(`No button ${label}`)
	}
	return found
}

/**
 * @param component the mounted component
 * @param label visible label of the select
 */
function select(component: VueWrapper, label: string) {
	const found = component.findAllComponents(NcSelect).find((candidate) => (candidate.props() as { inputLabel?: string }).inputLabel === label)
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
	api.me.mockResolvedValue(me())
	api.schedules.mockResolvedValue([office, { ...schedule, id: 2, areaId: 9, name: 'Sibling office' }])
	api.schedule.mockResolvedValue(office)
	api.resources.mockResolvedValue([resource({ scheduleId: 1, name: 'Meeting room' }), resource({ id: 11, scheduleId: 2, name: 'Foreign room' })])
	api.resourceTypes.mockResolvedValue([])
	api.resourceGroups.mockResolvedValue([])
	api.accessories.mockResolvedValue([])
	api.attributes.mockResolvedValue([])
	api.areas.mockResolvedValue([state, district])
	api.admins.mockResolvedValue({ scope: 'area', scopeId: 2, groups: ['district-board'], users: [{ id: 'bob', displayName: 'Bob' }] })
	api.setAdmins.mockImplementation((scope: string, scopeId: number, admins: object) => Promise.resolve({ scope, scopeId, ...admins }))
	api.permissions.mockResolvedValue([])
})

afterEach(() => {
	wrapper?.unmount()
	wrapper = null
})

describe('area helpers', () => {
	it('orders areas depth first and shows areas without a visible parent at the top', () => {
		const rows = areaRows([
			area({ id: 3, parentId: 2, name: 'Town' }),
			district,
			area({ id: 4, parentId: 99, name: 'Orphan' }),
			state,
		])

		expect(rows.map((row) => [row.area.name, row.depth])).toEqual([['Orphan', 0], ['State', 0], ['District', 1], ['Town', 2]])
	})

	it('finds an area and everything below it', () => {
		const areas = [state, district, area({ id: 3, parentId: 2 }), area({ id: 4, parentId: null })]

		expect([...descendantIds(areas, 2)].sort()).toEqual([2, 3])
		expect([...descendantIds(areas, 1)].sort()).toEqual([1, 2, 3])
	})
})

describe('admin store', () => {
	it('loads only what the user administers for the management', async () => {
		api.me.mockResolvedValue(me({ resources: [11], schedules: [1] }))
		const admin = useAdminStore()

		await admin.loadManagement()

		expect(admin.schedules.map((candidate) => candidate.id)).toEqual([1])
		expect(api.schedule).toHaveBeenCalledOnce()
		expect(admin.resources.map((candidate) => candidate.name)).toEqual(['Meeting room', 'Foreign room'])
		expect(admin.isAppAdmin).toBe(false)
		expect(admin.maySetUpIn(2)).toBe(true)
		expect(admin.maySetUpIn(9)).toBe(false)
		expect(admin.maySetUpIn(null)).toBe(false)
		expect(admin.loaded).toBe(true)
	})

	it('saves and deletes areas', async () => {
		api.createArea.mockResolvedValue(area({ id: 5, name: 'Town' }))
		api.updateArea.mockResolvedValue(area({ id: 5, name: 'City' }))
		api.deleteArea.mockResolvedValue(undefined)
		const admin = useAdminStore()

		await admin.saveArea(null, { name: 'Town', description: null, parentId: 2, sortOrder: 0 })
		await admin.saveArea(5, { name: 'City', description: null, parentId: 2, sortOrder: 0 })
		expect(admin.areas.map((candidate) => candidate.name)).toEqual(['City'])

		await admin.deleteArea(5)
		expect(admin.areas).toEqual([])
	})
})

describe('ManagementView', () => {
	it('shows the area tree with its schedules and resources', async () => {
		const view = await open(ManagementView)

		const text = view.text()
		for (const expected of ['State', 'District', 'North', 'District office', 'Meeting room']) {
			expect(text).toContain(expected)
		}
		expect(text).not.toContain('Sibling office')
		expect(text).not.toContain('Foreign room')
		expect(text).not.toContain('Add area')
		// The district may be deleted by its parent's administrator; the state only by app administrators.
		expect(document.querySelector('button[aria-label="Delete District"]')).not.toBeNull()
		expect(document.querySelector('button[aria-label="Delete State"]')).toBeNull()
		expect(document.querySelector('button[aria-label="Delete District office"]')).not.toBeNull()
	})

	it('explains when there is nothing to manage', async () => {
		api.me.mockResolvedValue(me({ canManage: false, areas: [], schedules: [] }))
		api.areas.mockResolvedValue([])
		api.resources.mockResolvedValue([])
		const view = await open(ManagementView)

		expect(view.text()).toContain('You do not administer any areas, schedules or resources.')
	})

	it('reports loading failures', async () => {
		api.areas.mockRejectedValue(new Error('offline'))
		await open(ManagementView)

		expect(dialogs.showError).toHaveBeenCalledWith('Could not load the management')
	})

	it('lets app administrators add top-level areas and schedules without an area', async () => {
		api.me.mockResolvedValue(me({ isAppAdmin: true }))
		const view = await open(ManagementView)

		expect(view.text()).toContain('Schedules without an area')
		button('Add area').click()
		await flushPromises()
		expect(view.findComponent(AreaEditor).props('parentId')).toBeNull()
		view.findComponent(AreaEditor).vm.$emit('close')
		await flushPromises()
		expect(view.emitted('changed')).toHaveLength(1)

		button('Add schedule').click()
		await flushPromises()
		expect(view.findComponent(ScheduleEditor).props('areaId')).toBeNull()
	})

	it('opens the editors for areas, schedules and resources', async () => {
		const view = await open(ManagementView)

		button('Add sub-area to District').click()
		await flushPromises()
		expect(view.findComponent(AreaEditor).props()).toMatchObject({ parentId: 2 })
		view.findComponent(AreaEditor).vm.$emit('close')
		await flushPromises()

		button('Add schedule to District').click()
		await flushPromises()
		expect(view.findComponent(ScheduleEditor).props('areaId')).toBe(2)
		view.findComponent(ScheduleEditor).vm.$emit('close')
		await flushPromises()

		button('Add resource to District office').click()
		await flushPromises()
		expect(view.findComponent(ResourceEditor).props('scheduleId')).toBe(1)
	})

	it('deletes after confirmation and reports refusals', async () => {
		const { ApiError } = await import('../api/client.ts')
		dialogs.showConfirmation.mockResolvedValueOnce(false).mockResolvedValue(true)
		api.deleteArea.mockRejectedValueOnce(new ApiError('Conflict', 409, { message: 'The area still has schedules' })).mockResolvedValue(undefined)
		const view = await open(ManagementView)

		button('Delete District').click()
		await flushPromises()
		expect(api.deleteArea).not.toHaveBeenCalled()

		button('Delete District').click()
		await flushPromises()
		expect(dialogs.showError).toHaveBeenCalledWith('Could not delete District')

		button('Delete District').click()
		await flushPromises()
		expect(dialogs.showSuccess).toHaveBeenCalledWith('Deleted')
		expect(view.text()).not.toContain('North')
		expect(view.emitted('changed')).toHaveLength(1)
	})
})

describe('AreaEditor', () => {
	beforeEach(() => {
		const admin = useAdminStore()
		admin.areas = [state, district, area({ id: 3, parentId: 2, name: 'Town' }), area({ id: 4, name: 'Other state', canEdit: false })]
	})

	it('creates a sub-area with administrators', async () => {
		api.createArea.mockImplementation((input) => Promise.resolve(area({ ...input, id: 7 })))
		const editor = await open(AreaEditor, { parentId: 2 })

		expect(api.admins).not.toHaveBeenCalled()
		expect((select(editor, 'Part of').props() as { modelValue?: unknown }).modelValue).toEqual({ id: 2, label: 'District' })
		editor.findAllComponents(NcTextField).find((field) => field.props('label') === 'Name')?.vm.$emit('update:modelValue', ' Town hall ')
		editor.findComponent(AdminPicker).vm.$emit('update:modelValue', { groups: [], users: [{ id: 'carol', displayName: 'Carol' }] })
		await flushPromises()
		await submit()

		expect(api.createArea).toHaveBeenCalledWith({ name: 'Town hall', description: null, parentId: 2, sortOrder: 0 })
		expect(api.setAdmins).toHaveBeenCalledWith('area', 7, { groups: [], users: [{ id: 'carol', displayName: 'Carol' }] })
		expect(editor.emitted('close')).toHaveLength(1)
	})

	it('edits an area but offers only parents outside of it', async () => {
		api.updateArea.mockImplementation((id, input) => Promise.resolve(area({ ...input, id })))
		const editor = await open(AreaEditor, { area: district })

		expect(api.admins).toHaveBeenCalledWith('area', 2)
		expect(editor.findComponent(AdminPicker).props('modelValue')).toEqual({ groups: ['district-board'], users: [{ id: 'bob', displayName: 'Bob' }] })
		const parents = select(editor, 'Part of')
		expect((parents.props() as { options?: { label: string }[] }).options?.map((option) => option.label)).toEqual(['State'])
		expect((parents.props() as { disabled?: boolean }).disabled).toBe(false)
		await submit()

		expect(api.updateArea).toHaveBeenCalledWith(2, { name: 'District', description: 'North', parentId: 1, sortOrder: 0 })
		expect(api.setAdmins).toHaveBeenCalledWith('area', 2, { groups: ['district-board'], users: [{ id: 'bob', displayName: 'Bob' }] })
	})

	it('keeps the parent of areas the user may not move', async () => {
		const editor = await open(AreaEditor, { area: state })

		expect((select(editor, 'Part of').props() as { disabled?: boolean, modelValue?: unknown }).disabled).toBe(true)
		expect((select(editor, 'Part of').props() as { modelValue?: unknown }).modelValue).toEqual({ id: null, label: 'Top level' })
	})

	it('shows field errors and other failures', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.updateArea.mockRejectedValueOnce(new ApiError('Invalid', 400, { message: 'Invalid', errors: [{ field: 'parentId', code: 'area_too_deep', message: 'Too deep' }] }))
		api.updateArea.mockRejectedValueOnce(new Error('offline'))
		await open(AreaEditor, { area: district })

		await submit()
		expect(document.body.textContent).toContain('Areas cannot be nested this deep')
		await submit()
		expect(document.body.textContent).toContain('Could not save the area')
	})
})

describe('AdminPicker', () => {
	it('searches users and groups and keeps them apart', async () => {
		api.searchGroups.mockResolvedValueOnce([{ id: 'board', label: 'Board', subline: '' }]).mockRejectedValueOnce(new Error('offline'))
		api.searchUsers.mockResolvedValueOnce([{ id: 'board', label: 'Board Member', subline: '' }]).mockResolvedValueOnce([])
		const picker = await open(AdminPicker, { label: 'Admins', modelValue: { groups: ['staff'], users: [{ id: 'alice', displayName: 'Alice' }] } })
		const search = picker.findComponent(NcSelect)

		expect((search.props() as { modelValue?: { label: string }[] }).modelValue?.map((option) => option.label)).toEqual(['staff (group)', 'Alice'])
		search.vm.$emit('search', ' ')
		search.vm.$emit('search', 'bo')
		await flushPromises()
		const options = (search.props() as { options?: { id: string, label: string }[] }).options ?? []
		expect(options.map((option) => [option.id, option.label])).toEqual([['group:board', 'Board (group)'], ['user:board', 'Board Member']])

		search.vm.$emit('update:modelValue', [...((search.props() as { modelValue?: unknown[] }).modelValue ?? []), ...options])
		expect(picker.emitted('update:modelValue')?.[0]).toEqual([{
			groups: ['staff', 'board'],
			users: [{ id: 'alice', displayName: 'Alice' }, { id: 'board', displayName: 'Board Member' }],
		}])
		await picker.setProps({ modelValue: { groups: ['staff', 'board'], users: [] } })
		expect((search.props() as { modelValue?: { label: string }[] }).modelValue?.map((option) => option.label)).toEqual(['staff (group)', 'Board (group)'])

		search.vm.$emit('search', 'x')
		await flushPromises()
		expect((search.props() as { options?: unknown[] }).options).toEqual([])
	})
})

describe('ScheduleEditor in an area', () => {
	it('creates a schedule in the given area and offers only areas the user may set up in', async () => {
		const admin = useAdminStore()
		admin.areas = [state, district, area({ id: 4, name: 'Other state', canEdit: false })]
		api.createSchedule.mockImplementation((input) => Promise.resolve({ ...input, id: 9 }))
		const editor = await open(ScheduleEditor, { areaId: 2 })

		const areas = select(editor, 'Area')
		expect((areas.props() as { options?: { label: string }[] }).options?.map((option) => option.label)).toEqual(['State', 'District'])
		expect((areas.props() as { modelValue?: unknown }).modelValue).toEqual({ id: 2, label: 'District' })
		areas.vm.$emit('update:modelValue', { id: 1, label: 'State' })
		editor.findAllComponents(NcTextField).find((field) => field.props('label') === 'Name')?.vm.$emit('update:modelValue', 'Office')
		await flushPromises()
		await submit()

		expect(api.createSchedule).toHaveBeenCalledWith(expect.objectContaining({ areaId: 1, name: 'Office' }))
	})

	it('does not let schedule administrators move their schedule', async () => {
		const admin = useAdminStore()
		admin.areas = []
		const editor = await open(ScheduleEditor, { schedule: { ...office, areaId: 9 } })

		const areas = select(editor, 'Area')
		expect((areas.props() as { disabled?: boolean }).disabled).toBe(true)
		expect((areas.props() as { modelValue?: unknown }).modelValue).toEqual({ id: 9, label: 'Another area' })
	})
})
