<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Admins, Area, AreaInput } from '../../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AdminPicker from './AdminPicker.vue'
import { descendantIds } from '../../admin/areas.ts'
import { api, ApiError } from '../../api/client.ts'
import { failureText } from '../../api/messages.ts'
import { fieldErrors } from '../../reservation/form.ts'
import { useAdminStore } from '../../stores/admin.ts'

const props = defineProps<{
	/** the area to change; a new one is created without it */
	area?: Area
	/** parent of a new area, null for a top-level area */
	parentId?: number | null
}>()

const emit = defineEmits<{
	close: []
}>()

interface ParentOption {
	id: number | null
	label: string
}

const admin = useAdminStore()
const form = ref<AreaInput>(props.area
	? { name: props.area.name, description: props.area.description, parentId: props.area.parentId, sortOrder: props.area.sortOrder }
	: { name: '', description: null, parentId: props.parentId ?? null, sortOrder: 0 })
const admins = ref<Admins>({ groups: [], users: [] })
const errors = ref<Record<string, string>>({})
const failure = ref('')
const saving = ref(false)

/** a new area or one the user may move */
const canMove = computed(() => props.area === undefined || props.area.canDelete)
const parentOptions = computed<ParentOption[]>(() => {
	const excluded = props.area ? descendantIds(admin.areas, props.area.id) : new Set<number>()
	const options: ParentOption[] = admin.areas
		.filter((candidate) => candidate.canEdit && !excluded.has(candidate.id))
		.map((candidate) => ({ id: candidate.id, label: candidate.name }))
	if (admin.isAppAdmin) {
		options.unshift({ id: null, label: t('interspace', 'Top level') })
	}
	const current = form.value.parentId
	if (!options.some((candidate) => candidate.id === current)) {
		const label = current === null ? t('interspace', 'Top level') : admin.areas.find((candidate) => candidate.id === current)?.name ?? t('interspace', 'Another area')
		options.push({ id: current, label })
	}
	return options
})
const parent = computed({
	get: () => parentOptions.value.find((candidate) => candidate.id === form.value.parentId),
	set: (picked) => {
		form.value.parentId = picked?.id ?? null
	},
})

onMounted(async () => {
	if (props.area) {
		try {
			const current = await api.admins('area', props.area.id)
			admins.value = { groups: current.groups, users: current.users }
		} catch {
			admins.value = { groups: [], users: [] }
		}
	}
})

/**
 * Save the area and its administrators.
 */
async function save(): Promise<void> {
	saving.value = true
	errors.value = {}
	failure.value = ''
	try {
		const description = form.value.description?.trim() ?? ''
		const saved = await admin.saveArea(props.area?.id ?? null, {
			...form.value,
			name: form.value.name.trim(),
			description: description === '' ? null : description,
			sortOrder: Number(form.value.sortOrder),
		})
		if (props.area || admins.value.groups.length > 0 || admins.value.users.length > 0) {
			await admin.saveAdmins('area', saved.id, admins.value)
		}
		emit('close')
	} catch (error) {
		if (error instanceof ApiError && (error.body?.errors?.length ?? 0) > 0) {
			errors.value = fieldErrors(error.body)
		} else {
			failure.value = failureText(error, t('interspace', 'Could not save the area'))
		}
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<NcDialog
		:name="area ? t('interspace', 'Edit area') : t('interspace', 'New area')"
		isForm
		:open="true"
		@update:open="(open) => !open && emit('close')"
		@submit="save">
		<div class="area-editor">
			<NcNoteCard v-if="failure" type="error" :text="failure" />
			<NcTextField
				v-model="form.name"
				:label="t('interspace', 'Name')"
				:error="errors.name !== undefined"
				:helperText="errors.name ?? ''"
				required />
			<NcTextArea
				:modelValue="form.description ?? ''"
				:label="t('interspace', 'Description')"
				resize="vertical"
				@update:modelValue="(value) => form.description = value" />
			<NcSelect
				v-model="parent"
				:options="parentOptions"
				:inputLabel="t('interspace', 'Part of')"
				:disabled="!canMove"
				:clearable="false" />
			<p v-if="errors.parentId" class="area-editor__error">
				{{ errors.parentId }}
			</p>
			<NcTextField
				v-model.number="form.sortOrder"
				type="number"
				:label="t('interspace', 'Position')"
				:error="errors.sortOrder !== undefined"
				:helperText="errors.sortOrder ?? t('interspace', 'Areas with lower numbers come first.')" />
			<AdminPicker v-model="admins" :label="t('interspace', 'People and groups who administer this area')" />
			<p class="area-editor__hint">
				{{ t('interspace', 'They manage its sub-areas, schedules and resources, but not who may book outside of it.') }}
			</p>
		</div>

		<template #actions>
			<NcButton variant="tertiary" @click="emit('close')">
				{{ t('interspace', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" type="submit" :disabled="saving">
				{{ t('interspace', 'Save') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style scoped>
.area-editor {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding-block-end: calc(var(--default-grid-baseline) * 2);
}

.area-editor__hint {
	margin: calc(var(--default-grid-baseline) * -2) 0 0;
	color: var(--color-text-maxcontrast);
}

.area-editor__error {
	margin: 0;
	color: var(--color-text-error, var(--color-error));
}
</style>
