<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Admins } from '../../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { api } from '../../api/client.ts'

interface AdminOption {
	/** unique among users and groups, e.g. "group:staff" */
	id: string
	label: string
	kind: 'user' | 'group'
	principalId: string
	name: string
}

/** Nextcloud groups and users */
const admins = defineModel<Admins>({ required: true })

defineProps<{
	/** visible label of the picker */
	label: string
	disabled?: boolean
}>()

const found = ref<AdminOption[]>([])
const searching = ref(false)
const groupNames = ref<Record<string, string>>({})

/**
 * @param kind user or group
 * @param principalId Nextcloud user or group ID
 * @param name display name
 */
function option(kind: 'user' | 'group', principalId: string, name: string): AdminOption {
	return {
		id: `${kind}:${principalId}`,
		label: kind === 'group' ? t('interspace', '{name} (group)', { name }) : name,
		kind,
		principalId,
		name,
	}
}

const selected = computed<AdminOption[]>({
	get: () => [
		...admins.value.groups.map((id) => option('group', id, groupNames.value[id] ?? id)),
		...admins.value.users.map((user) => option('user', user.id, user.displayName)),
	],
	set: (options) => {
		for (const picked of options.filter((candidate) => candidate.kind === 'group')) {
			groupNames.value[picked.principalId] = picked.name
		}
		admins.value = {
			groups: options.filter((candidate) => candidate.kind === 'group').map((candidate) => candidate.principalId),
			users: options.filter((candidate) => candidate.kind === 'user').map((candidate) => ({ id: candidate.principalId, displayName: candidate.name })),
		}
	},
})

/**
 * Search Nextcloud groups and users.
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
		const [groups, users] = await Promise.all([api.searchGroups(term), api.searchUsers(term)])
		found.value = [
			...groups.map((group) => option('group', group.id, group.label)),
			...users.map((user) => option('user', user.id, user.label)),
		]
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
