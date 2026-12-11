<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { AttributeValues } from '../../api/types.ts'

import { mdiDelete, mdiPencil, mdiPlus } from '@mdi/js'
import { showConfirmation, showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AttributeFields from '../AttributeFields.vue'
import { ApiError } from '../../api/client.ts'
import { failureText } from '../../api/messages.ts'
import { attributeErrors, attributeInput, attributesFor } from '../../attributes.ts'
import { useAdminStore } from '../../stores/admin.ts'

interface Entry {
	id: number
	name: string
	detail: string | null
	parentId: number | null
	attributes: AttributeValues
}

const props = defineProps<{
	/** resource types (with description) or resource groups (with parent) */
	kind: 'type' | 'group'
}>()

const admin = useAdminStore()
const editing = ref<{ id: number | null, name: string, description: string, parentId: number | null, attributes: AttributeValues } | null>(null)
const error = ref('')
const errorsByAttribute = ref<Record<number, string>>({})
const typeAttributes = computed(() => props.kind === 'type' ? attributesFor(admin.attributes, 'resource_type', true) : [])
const saving = ref(false)

const entries = computed<Entry[]>(() => (props.kind === 'type'
	? admin.types.map((type) => ({ id: type.id, name: type.name, detail: type.description, parentId: null, attributes: type.attributes }))
	: admin.groups.map((group) => ({
			id: group.id,
			name: group.name,
			detail: admin.groups.find((parent) => parent.id === group.parentId)?.name ?? null,
			parentId: group.parentId,
			attributes: {},
		}))).sort((a, b) => a.name.localeCompare(b.name)))

const labels = computed(() => props.kind === 'type'
	? { add: t('interspace', 'Add type'), create: t('interspace', 'New resource type'), edit: t('interspace', 'Edit resource type'), empty: t('interspace', 'No resource types yet.') }
	: { add: t('interspace', 'Add group'), create: t('interspace', 'New resource group'), edit: t('interspace', 'Edit resource group'), empty: t('interspace', 'No resource groups yet.') })

// A group cannot become its own parent.
const parentOptions = computed(() => admin.groups
	.filter((group) => group.id !== editing.value?.id)
	.map((group) => ({ id: group.id, label: group.name })))
const selectedParent = computed({
	get: () => parentOptions.value.find((option) => option.id === editing.value?.parentId) ?? null,
	set: (option) => {
		if (editing.value) {
			editing.value.parentId = option?.id ?? null
		}
	},
})

/**
 * @param entry the entry to edit, or undefined for a new one
 */
function edit(entry?: Entry): void {
	error.value = ''
	errorsByAttribute.value = {}
	editing.value = entry
		? { id: entry.id, name: entry.name, description: props.kind === 'type' ? entry.detail ?? '' : '', parentId: entry.parentId, attributes: { ...entry.attributes } }
		: { id: null, name: '', description: '', parentId: null, attributes: {} }
}

/**
 * Save the edited entry.
 */
async function save(): Promise<void> {
	if (!editing.value) {
		return
	}
	const { id, name, description, parentId, attributes } = editing.value
	saving.value = true
	try {
		if (props.kind === 'type') {
			await admin.saveType(id, name.trim(), description.trim() === '' ? null : description.trim(), attributeInput(attributes, typeAttributes.value))
		} else {
			await admin.saveGroup(id, name.trim(), parentId)
		}
		editing.value = null
	} catch (caught) {
		errorsByAttribute.value = caught instanceof ApiError ? attributeErrors(caught.body) : {}
		error.value = Object.keys(errorsByAttribute.value).length > 0 ? '' : failureText(caught, t('interspace', 'Could not save'))
	} finally {
		saving.value = false
	}
}

/**
 * Delete an entry after confirmation.
 *
 * @param entry the entry to delete
 */
async function remove(entry: Entry): Promise<void> {
	const confirmed = await showConfirmation({
		name: t('interspace', 'Delete {name}?', { name: entry.name }),
		text: t('interspace', 'Resources that use it keep working without it.'),
		labelConfirm: t('interspace', 'Delete'),
		labelReject: t('interspace', 'Keep'),
		severity: 'warning',
	}).catch(() => false)
	if (!confirmed) {
		return
	}
	try {
		await (props.kind === 'type' ? admin.deleteType(entry.id) : admin.deleteGroup(entry.id))
	} catch (caught) {
		showError(failureText(caught, t('interspace', 'Could not delete {name}', { name: entry.name })))
	}
}
</script>

<template>
	<div class="catalog-list">
		<p v-if="entries.length === 0" class="catalog-list__empty">
			{{ labels.empty }}
		</p>
		<ul v-else class="catalog-list__items">
			<li v-for="entry in entries" :key="entry.id" class="catalog-list__item">
				<span class="catalog-list__name">
					{{ entry.name }}
					<span v-if="entry.detail" class="catalog-list__detail">{{ entry.detail }}</span>
				</span>
				<NcButton variant="tertiary" :aria-label="t('interspace', 'Edit {name}', { name: entry.name })" @click="edit(entry)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiPencil" />
					</template>
				</NcButton>
				<NcButton variant="tertiary" :aria-label="t('interspace', 'Delete {name}', { name: entry.name })" @click="remove(entry)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiDelete" />
					</template>
				</NcButton>
			</li>
		</ul>
		<NcButton variant="secondary" @click="edit()">
			<template #icon>
				<NcIconSvgWrapper :path="mdiPlus" />
			</template>
			{{ labels.add }}
		</NcButton>

		<NcDialog
			v-if="editing"
			:name="editing.id === null ? labels.create : labels.edit"
			isForm
			:open="true"
			@update:open="(open) => !open && (editing = null)"
			@submit="save">
			<div class="catalog-list__form">
				<NcTextField
					v-model="editing.name"
					:label="t('interspace', 'Name')"
					:error="error !== ''"
					:helperText="error"
					required />
				<template v-if="kind === 'type'">
					<NcTextField v-model="editing.description" :label="t('interspace', 'Description')" />
					<AttributeFields v-model="editing.attributes" :attributes="typeAttributes" :errors="errorsByAttribute" />
				</template>
				<NcSelect
					v-else
					v-model="selectedParent"
					:options="parentOptions"
					:inputLabel="t('interspace', 'Parent group')"
					:placeholder="t('interspace', 'None')" />
			</div>
			<template #actions>
				<NcButton variant="tertiary" @click="editing = null">
					{{ t('interspace', 'Cancel') }}
				</NcButton>
				<NcButton variant="primary" type="submit" :disabled="saving">
					{{ t('interspace', 'Save') }}
				</NcButton>
			</template>
		</NcDialog>
	</div>
</template>

<style scoped>
.catalog-list {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: calc(var(--default-grid-baseline) * 2);
}

.catalog-list__items {
	width: 100%;
	max-width: calc(var(--default-grid-baseline) * 150);
	margin: 0;
	padding: 0;
	list-style: none;
}

.catalog-list__item {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
	border-block-end: 1px solid var(--color-border);
}

.catalog-list__name {
	flex: 1;
	padding-block: var(--default-grid-baseline);
}

.catalog-list__detail,
.catalog-list__empty {
	color: var(--color-text-maxcontrast);
}

.catalog-list__detail {
	margin-inline-start: calc(var(--default-grid-baseline) * 2);
}

.catalog-list__form {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding-block-end: calc(var(--default-grid-baseline) * 2);
}
</style>
