<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { AccessLevel, Permission, PrincipalType } from '../../api/types.ts'

import { mdiAccount, mdiAccountGroup, mdiDelete } from '@mdi/js'
import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { api } from '../../api/client.ts'

interface PrincipalOption {
	key: string
	type: PrincipalType
	id: string
	label: string
}

/** who may view or book the resource; an empty list lets everybody book */
const permissions = defineModel<Permission[]>({ required: true })

const found = ref<PrincipalOption[]>([])
const searching = ref(false)

const levels = computed<{ id: AccessLevel, label: string }[]>(() => [
	{ id: 'view', label: t('interspace', 'May view') },
	{ id: 'book', label: t('interspace', 'May book') },
])

/**
 * Search users and groups that are not on the list yet.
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
		const [users, groups] = await Promise.all([api.searchUsers(term), api.searchGroups(term)])
		found.value = [
			...groups.map((group) => ({ key: `group:${group.id}`, type: 'group' as const, id: group.id, label: group.label })),
			...users.map((user) => ({ key: `user:${user.id}`, type: 'user' as const, id: user.id, label: user.label })),
		].filter((option) => !permissions.value.some((entry) => entry.type === option.type && entry.id === option.id))
	} catch {
		found.value = []
	} finally {
		searching.value = false
	}
}

/**
 * Give a user or group booking access.
 *
 * @param option the chosen user or group
 */
function add(option: PrincipalOption | null): void {
	if (option !== null) {
		permissions.value = [...permissions.value, { type: option.type, id: option.id, level: 'book' }]
		found.value = []
	}
}

/**
 * @param index position of the entry
 * @param level the new access level
 */
function setLevel(index: number, level: AccessLevel): void {
	permissions.value = permissions.value.map((entry, position) => (position === index ? { ...entry, level } : entry))
}

/**
 * @param index position of the entry to remove
 */
function remove(index: number): void {
	permissions.value = permissions.value.filter((_, position) => position !== index)
}
</script>

<template>
	<div class="permission-editor">
		<NcNoteCard
			v-if="permissions.length === 0"
			type="info"
			:text="t('interspace', 'Everybody may book this resource. Add people or groups to restrict access.')" />
		<ul v-else class="permission-editor__list">
			<li v-for="(entry, index) in permissions" :key="`${entry.type}:${entry.id}`" class="permission-editor__entry">
				<NcIconSvgWrapper :path="entry.type === 'group' ? mdiAccountGroup : mdiAccount" />
				<span class="permission-editor__name">{{ entry.id }}</span>
				<NcSelect
					:modelValue="levels.find((level) => level.id === entry.level)"
					:options="levels"
					:inputLabel="t('interspace', 'Access for {name}', { name: entry.id })"
					labelOutside
					:clearable="false"
					@update:modelValue="(level) => level && setLevel(index, level.id)" />
				<NcButton
					variant="tertiary"
					:aria-label="t('interspace', 'Remove {name}', { name: entry.id })"
					@click="remove(index)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiDelete" />
					</template>
				</NcButton>
			</li>
		</ul>
		<NcSelect
			:modelValue="null"
			:options="found"
			:loading="searching"
			:filterable="false"
			:inputLabel="t('interspace', 'Add a person or group')"
			label="label"
			@search="search"
			@update:modelValue="add" />
	</div>
</template>

<style scoped>
.permission-editor {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
}

.permission-editor__list {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
	margin: 0;
	padding: 0;
	list-style: none;
}

.permission-editor__entry {
	display: flex;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
}

.permission-editor__name {
	flex: 1;
	overflow: hidden;
	text-overflow: ellipsis;
}
</style>
