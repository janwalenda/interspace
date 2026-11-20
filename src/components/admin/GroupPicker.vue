<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import { computed, ref } from 'vue'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { api } from '../../api/client.ts'

interface GroupOption {
	id: string
	label: string
}

/** Nextcloud group IDs */
const groupIds = defineModel<string[]>({ required: true })

defineProps<{
	/** visible label of the picker */
	label: string
	disabled?: boolean
}>()

const found = ref<GroupOption[]>([])
const searching = ref(false)
const names = ref<Record<string, string>>({})

const selected = computed<GroupOption[]>({
	get: () => groupIds.value.map((id) => ({ id, label: names.value[id] ?? id })),
	set: (options) => {
		for (const option of options) {
			names.value[option.id] = option.label
		}
		groupIds.value = options.map((option) => option.id)
	},
})

/**
 * Search Nextcloud groups.
 *
 * @param term what the user typed
 */
async function search(term: string): Promise<void> {
	if (term.trim() === '') {
		found.value = []
		return
	}
	searching.value = true
	try {
		found.value = (await api.searchGroups(term)).map((group) => ({ id: group.id, label: group.label }))
	} catch {
		found.value = []
	} finally {
		searching.value = false
	}
}
</script>

<template>
	<NcSelect
		v-model="selected"
		:options="found"
		:inputLabel="label"
		:loading="searching"
		:disabled="disabled"
		:filterable="false"
		multiple
		keepOpen
		@search="search" />
</template>
