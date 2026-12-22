/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Accessory, AccessoryInput, Admins, AdminScope, Area, AreaInput, Attribute, AttributeInput, AttributeValues, Blackout, Permission, Quota, QuotaInput, Resource, ResourceGroup, ResourceInput, ResourceType, ScheduleDetails, ScheduleInput, Settings } from '../api/types.ts'

import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { api } from '../api/client.ts'

/**
 * Everything the administration page and the management view manage. Changes go to the server
 * first and are then applied to the local copy with the server's answer.
 */
export const useAdminStore = defineStore('admin', () => {
	const schedules = ref<ScheduleDetails[]>([])
	const resources = ref<Resource[]>([])
	const types = ref<ResourceType[]>([])
	const groups = ref<ResourceGroup[]>([])
	const settings = ref<Settings>({ pendingBlocksSlots: true })
	const appAdmins = ref<Admins>({ groups: [], users: [] })
	const areas = ref<Area[]>([])
	const blackouts = ref<Blackout[]>([])
	const accessories = ref<Accessory[]>([])
	const attributes = ref<Attribute[]>([])
	const quotas = ref<Quota[]>([])
	const loading = ref(false)
	const loaded = ref(false)
	const isAppAdmin = ref(false)

	const byName = <T extends { name: string }>(items: T[]): T[] => [...items].sort((a, b) => a.name.localeCompare(b.name))
	const sortedSchedules = computed(() => byName(schedules.value))

	/**
	 * Load all administration data.
	 */
	async function load(): Promise<void> {
		loading.value = true
		try {
			const [scheduleList, resourceList, typeList, groupList, currentSettings, admins, blackoutList, accessoryList, attributeList, quotaList, areaList] = await Promise.all([
				api.schedules(),
				api.resources(),
				api.resourceTypes(),
				api.resourceGroups(),
				api.settings(),
				api.admins('app'),
				api.blackouts(),
				api.accessories(),
				api.attributes(),
				api.quotas(),
				api.areas(),
			])
			schedules.value = await Promise.all(scheduleList.map((schedule) => api.schedule(schedule.id)))
			resources.value = resourceList
			types.value = typeList
			groups.value = groupList
			settings.value = currentSettings
			appAdmins.value = { groups: admins.groups, users: admins.users }
			areas.value = areaList
			isAppAdmin.value = true
			blackouts.value = blackoutList
			accessories.value = accessoryList
			attributes.value = attributeList
			quotas.value = quotaList
			loaded.value = true
		} finally {
			loading.value = false
		}
	}

	/**
	 * Load what the current user administers for the management view: their areas, schedules and
	 * resources, plus the catalog their editors need. App-wide settings are not loaded.
	 */
	async function loadManagement(): Promise<void> {
		loading.value = true
		try {
			const [me, scheduleList, resourceList, typeList, groupList, accessoryList, attributeList, areaList] = await Promise.all([
				api.me(),
				api.schedules(),
				api.resources(),
				api.resourceTypes(),
				api.resourceGroups(),
				api.accessories(),
				api.attributes(),
				api.areas(),
			])
			const administered = new Set(me.schedules)
			const ownResources = new Set(me.resources)
			schedules.value = await Promise.all(scheduleList
				.filter((schedule) => administered.has(schedule.id))
				.map((schedule) => api.schedule(schedule.id)))
			resources.value = resourceList.filter((resource) => administered.has(resource.scheduleId) || ownResources.has(resource.id))
			types.value = typeList
			groups.value = groupList
			accessories.value = accessoryList
			attributes.value = attributeList
			areas.value = areaList
			isAppAdmin.value = me.isAppAdmin
			loaded.value = true
		} finally {
			loading.value = false
		}
	}

	/**
	 * Whether the user may create, move and delete schedules and areas in an area. Outside of any
	 * area (null) only app administrators may.
	 *
	 * @param areaId ID of the area, null for none
	 */
	function maySetUpIn(areaId: number | null): boolean {
		return areaId === null ? isAppAdmin.value : areas.value.some((area) => area.id === areaId && area.canEdit)
	}

	/**
	 * @param scheduleId ID of the schedule
	 */
	function resourcesOf(scheduleId: number): Resource[] {
		return resources.value.filter((resource) => resource.scheduleId === scheduleId)
	}

	/**
	 * Replace an item in a list by ID, or append it.
	 *
	 * @param list the list to change
	 * @param item the new version of the item
	 */
	function upsert<T extends { id: number }>(list: T[], item: T): T[] {
		return list.some((existing) => existing.id === item.id)
			? list.map((existing) => (existing.id === item.id ? item : existing))
			: [...list, item]
	}

	/**
	 * Create a schedule, or update it when an ID is given.
	 *
	 * @param id ID of the schedule to update, null to create one
	 * @param input the schedule
	 */
	async function saveSchedule(id: number | null, input: ScheduleInput): Promise<ScheduleDetails> {
		const saved = id === null ? await api.createSchedule(input) : await api.updateSchedule(id, input)
		schedules.value = upsert(schedules.value, saved)
		return saved
	}

	/**
	 * @param id ID of the schedule
	 */
	async function deleteSchedule(id: number): Promise<void> {
		await api.deleteSchedule(id)
		schedules.value = schedules.value.filter((schedule) => schedule.id !== id)
	}

	/**
	 * Create an area, or update it when an ID is given.
	 *
	 * @param id ID of the area to update, null to create one
	 * @param input the area
	 */
	async function saveArea(id: number | null, input: AreaInput): Promise<Area> {
		const saved = id === null ? await api.createArea(input) : await api.updateArea(id, input)
		areas.value = upsert(areas.value, saved)
		return saved
	}

	/**
	 * @param id ID of the area
	 */
	async function deleteArea(id: number): Promise<void> {
		await api.deleteArea(id)
		areas.value = areas.value.filter((area) => area.id !== id)
	}

	/**
	 * Create a resource, or update it when an ID is given.
	 *
	 * @param id ID of the resource to update, null to create one
	 * @param input the resource
	 */
	async function saveResource(id: number | null, input: ResourceInput): Promise<Resource> {
		const saved = id === null ? await api.createResource(input) : await api.updateResource(id, input)
		resources.value = upsert(resources.value, saved)
		return saved
	}

	/**
	 * @param id ID of the resource
	 */
	async function deleteResource(id: number): Promise<void> {
		await api.deleteResource(id)
		resources.value = resources.value.filter((resource) => resource.id !== id)
	}

	/**
	 * @param resourceId ID of the resource
	 * @param permissions who may view or book the resource; empty means everybody may book
	 */
	function savePermissions(resourceId: number, permissions: Permission[]): Promise<Permission[]> {
		return api.setPermissions(resourceId, permissions)
	}

	/**
	 * Create a resource type, or update it when an ID is given.
	 *
	 * @param id ID of the type to update, null to create one
	 * @param name name of the type
	 * @param description optional description
	 * @param attributeValues custom attribute values
	 */
	async function saveType(id: number | null, name: string, description: string | null, attributeValues: AttributeValues = {}): Promise<void> {
		const saved = id === null ? await api.createResourceType(name, description, attributeValues) : await api.updateResourceType(id, name, description, attributeValues)
		types.value = upsert(types.value, saved)
	}

	/**
	 * @param id ID of the resource type
	 */
	async function deleteType(id: number): Promise<void> {
		await api.deleteResourceType(id)
		types.value = types.value.filter((type) => type.id !== id)
	}

	/**
	 * Create a resource group, or update it when an ID is given.
	 *
	 * @param id ID of the group to update, null to create one
	 * @param name name of the group
	 * @param parentId optional parent group
	 */
	async function saveGroup(id: number | null, name: string, parentId: number | null): Promise<void> {
		const saved = id === null ? await api.createResourceGroup(name, parentId) : await api.updateResourceGroup(id, name, parentId)
		groups.value = upsert(groups.value, saved)
	}

	/**
	 * @param id ID of the resource group
	 */
	async function deleteGroup(id: number): Promise<void> {
		await api.deleteResourceGroup(id)
		groups.value = groups.value.filter((group) => group.id !== id)
	}

	/**
	 * Show a saved blackout; the editor talks to the API itself because saving has two steps.
	 *
	 * @param blackout the blackout as saved by the server
	 */
	function blackoutSaved(blackout: Blackout): void {
		blackouts.value = upsert(blackouts.value, blackout).sort((a, b) => a.start.localeCompare(b.start))
	}

	/**
	 * @param id ID of the blackout
	 */
	async function deleteBlackout(id: number): Promise<void> {
		await api.deleteBlackout(id)
		blackouts.value = blackouts.value.filter((blackout) => blackout.id !== id)
	}

	/**
	 * Create an accessory, or update it when an ID is given.
	 *
	 * @param id ID of the accessory to update, null to create one
	 * @param input the accessory
	 */
	async function saveAccessory(id: number | null, input: AccessoryInput): Promise<Accessory> {
		const saved = id === null ? await api.createAccessory(input) : await api.updateAccessory(id, input)
		accessories.value = byName(upsert(accessories.value, saved))
		return saved
	}

	/**
	 * @param id ID of the accessory
	 */
	async function deleteAccessory(id: number): Promise<void> {
		await api.deleteAccessory(id)
		accessories.value = accessories.value.filter((accessory) => accessory.id !== id)
	}

	/**
	 * Create a custom attribute, or update it when an ID is given.
	 *
	 * @param id ID of the attribute to update, null to create one
	 * @param input the attribute
	 */
	async function saveAttribute(id: number | null, input: AttributeInput): Promise<Attribute> {
		const saved = id === null ? await api.createAttribute(input) : await api.updateAttribute(id, input)
		attributes.value = upsert(attributes.value, saved)
		return saved
	}

	/**
	 * @param id ID of the attribute
	 */
	async function deleteAttribute(id: number): Promise<void> {
		await api.deleteAttribute(id)
		attributes.value = attributes.value.filter((attribute) => attribute.id !== id)
	}

	/**
	 * Create a quota, or update it when an ID is given.
	 *
	 * @param id ID of the quota to update, null to create one
	 * @param input the quota
	 */
	async function saveQuota(id: number | null, input: QuotaInput): Promise<Quota> {
		const saved = id === null ? await api.createQuota(input) : await api.updateQuota(id, input)
		quotas.value = upsert(quotas.value, saved)
		return saved
	}

	/**
	 * @param id ID of the quota
	 */
	async function deleteQuota(id: number): Promise<void> {
		await api.deleteQuota(id)
		quotas.value = quotas.value.filter((quota) => quota.id !== id)
	}

	/**
	 * @param changed the new global settings
	 */
	async function saveSettings(changed: Settings): Promise<void> {
		settings.value = await api.updateSettings(changed)
	}

	/**
	 * Replace the administrators of a scope.
	 *
	 * @param scope app, area, schedule or resource
	 * @param scopeId area, schedule or resource ID, null for the app
	 * @param admins Nextcloud groups and users
	 */
	async function saveAdmins(scope: AdminScope, scopeId: number | null, admins: Admins): Promise<Admins> {
		const saved = await api.setAdmins(scope, scopeId, admins)
		const result = { groups: saved.groups, users: saved.users }
		if (scope === 'app') {
			appAdmins.value = result
		}
		return result
	}

	return {
		schedules,
		sortedSchedules,
		resources,
		types,
		groups,
		settings,
		appAdmins,
		areas,
		blackouts,
		accessories,
		attributes,
		quotas,
		loading,
		loaded,
		isAppAdmin,
		load,
		maySetUpIn,
		loadManagement,
		resourcesOf,
		saveArea,
		deleteArea,
		saveSchedule,
		deleteSchedule,
		saveResource,
		deleteResource,
		savePermissions,
		saveType,
		deleteType,
		saveGroup,
		deleteGroup,
		saveSettings,
		saveAdmins,
		blackoutSaved,
		deleteBlackout,
		saveAccessory,
		deleteAccessory,
		saveQuota,
		deleteQuota,
		saveAttribute,
		deleteAttribute,
	}
})
