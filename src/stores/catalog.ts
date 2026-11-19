/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Me, Resource, Schedule } from '../api/types.ts'

import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { api } from '../api/client.ts'

/**
 * The current user, schedules and visible resources.
 */
export const useCatalogStore = defineStore('catalog', () => {
	const me = ref<Me | null>(null)
	const schedules = ref<Schedule[]>([])
	const resources = ref<Resource[]>([])
	const loading = ref(false)
	const loaded = ref(false)

	/**
	 * Load the current user, schedules and visible resources.
	 *
	 */
	async function load(): Promise<void> {
		loading.value = true
		try {
			const [user, scheduleList, resourceList] = await Promise.all([api.me(), api.schedules(), api.resources()])
			me.value = user
			schedules.value = scheduleList
			resources.value = resourceList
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

	return { me, schedules, resources, loading, loaded, isAppAdmin, load, resourcesOf, resource }
})
