/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Accessory, Attribute, Me, Resource, Schedule } from '../api/types.ts'

import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { api } from '../api/client.ts'

/**
 * The current user, schedules, visible resources and accessories.
 */
export const useCatalogStore = defineStore('catalog', () => {
	const me = ref<Me | null>(null)
	const schedules = ref<Schedule[]>([])
	const resources = ref<Resource[]>([])
	const accessories = ref<Accessory[]>([])
	const attributes = ref<Attribute[]>([])
	const loading = ref(false)
	const loaded = ref(false)

	/**
	 * Load the current user, schedules, visible resources, accessories and custom attributes.
	 *
	 */
	async function load(): Promise<void> {
		loading.value = true
		try {
			const [user, scheduleList, resourceList, accessoryList, attributeList] = await Promise.all([api.me(), api.schedules(), api.resources(), api.accessories(), api.attributes()])
			me.value = user
			schedules.value = scheduleList
			resources.value = resourceList
			accessories.value = accessoryList
			attributes.value = attributeList
			loaded.value = true
		} finally {
			loading.value = false
		}
	}

	/**
	 * Resources of a schedule in display order.
	 *
	 * @param scheduleId ID of the schedule
	 */
	function resourcesOf(scheduleId: number): Resource[] {
		return resources.value.filter((resource) => resource.scheduleId === scheduleId)
	}

	/**
	 * A resource by ID, if the user can see it.
	 *
	 * @param id ID of the resource
	 */
	function resource(id: number): Resource | undefined {
		return resources.value.find((candidate) => candidate.id === id)
	}

	const isAppAdmin = computed(() => me.value?.isAppAdmin ?? false)
	const canManage = computed(() => me.value?.canManage ?? false)

	return { me, schedules, resources, accessories, attributes, loading, loaded, isAppAdmin, canManage, load, resourcesOf, resource }
})
