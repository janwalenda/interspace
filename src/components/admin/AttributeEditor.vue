<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Attribute, AttributeEntity, AttributeType } from '../../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { ApiError } from '../../api/client.ts'
import { failureText } from '../../api/messages.ts'
import { entityName, typeName } from '../../attributes.ts'
import { fieldErrors } from '../../reservation/form.ts'
import { useAdminStore } from '../../stores/admin.ts'

interface Option<T> {
	id: T
	label: string
}

const props = defineProps<{
	/** the attribute to change; a new one is created without it */
	attribute?: Attribute
	/** what a new attribute describes */
	entity?: AttributeEntity
}>()
const emit = defineEmits<{
	close: []
}>()
const ENTITIES: AttributeEntity[] = ['reservation', 'resource', 'resource_type']
const TYPES: AttributeType[] = ['text', 'multiline', 'select', 'checkbox', 'date']

const admin = useAdminStore()
const entity = ref<AttributeEntity>(props.attribute?.entity ?? props.entity ?? 'reservation')
const type = ref<AttributeType>(props.attribute?.type ?? 'text')
const label = ref(props.attribute?.label ?? '')
const options = ref((props.attribute?.options ?? []).join('\n'))
const pattern = ref(props.attribute?.pattern ?? '')
const required = ref(props.attribute?.required ?? false)
const adminOnly = ref(props.attribute?.adminOnly ?? false)
const sortOrder = ref(props.attribute?.sortOrder ?? 0)
const errors = ref<Record<string, string>>({})
const failure = ref('')
const saving = ref(false)

const entityOptions = computed<Option<AttributeEntity>[]>(() => ENTITIES.map((id) => ({ id, label: entityName(id) })))
const typeOptions = computed<Option<AttributeType>[]>(() => TYPES.map((id) => ({ id, label: typeName(id) })))
const selectedEntity = computed<Option<AttributeEntity> | null>({
	get: () => entityOptions.value.find((option) => option.id === entity.value) ?? null,
	set: (option) => {
		entity.value = option?.id ?? entity.value
	},
})
const selectedType = computed<Option<AttributeType> | null>({
	get: () => typeOptions.value.find((option) => option.id === type.value) ?? null,
	set: (option) => {
		type.value = option?.id ?? type.value
	},
})
const takesPattern = computed(() => type.value === 'text' || type.value === 'multiline')

/**
 * Save the attribute and close the dialog.
 */
async function save(): Promise<void> {
	saving.value = true
	errors.value = {}
	failure.value = ''
	try {
		const trimmedPattern = pattern.value.trim()
		await admin.saveAttribute(props.attribute?.id ?? null, {
			entity: entity.value,
			type: type.value,
			label: label.value.trim(),
			required: required.value,
			pattern: takesPattern.value && trimmedPattern !== '' ? trimmedPattern : null,
			options: type.value === 'select' ? options.value.split('\n').map((option) => option.trim()).filter((option) => option !== '') : [],
			adminOnly: adminOnly.value,
			sortOrder: sortOrder.value,
		})
		emit('close')
	} catch (error) {
		if (error instanceof ApiError && (error.body?.errors?.length ?? 0) > 0) {
			errors.value = fieldErrors(error.body)
		} else {
			failure.value = failureText(error, t('interspace', 'Could not save the field'))
		}
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<NcDialog
		:name="attribute ? t('interspace', 'Edit field') : t('interspace', 'New field')"
		size="normal"
		isForm
		:open="true"
		@update:open="(open) => !open && emit('close')"
		@submit="save">
		<div class="attribute-editor">
			<NcNoteCard v-if="failure" type="error" :text="failure" />
			<NcTextField
				v-model="label"
				:label="t('interspace', 'Label')"
				:error="errors.label !== undefined"
				:helperText="errors.label ?? ''"
				required />
			<div class="attribute-editor__row">
				<NcSelect
					v-model="selectedEntity"
					:options="entityOptions"
					:inputLabel="t('interspace', 'Applies to')"
					:disabled="attribute !== undefined"
					:clearable="false" />
				<NcSelect
					v-model="selectedType"
					:options="typeOptions"
					:inputLabel="t('interspace', 'Kind of field')"
					:clearable="false" />
			</div>
			<NcTextArea
				v-if="type === 'select'"
				v-model="options"
				:label="t('interspace', 'Options, one per line')"
				:error="errors.options !== undefined"
				:helperText="errors.options ?? ''"
				resize="vertical" />
			<NcTextField
				v-if="takesPattern"
				v-model="pattern"
				:label="t('interspace', 'Format as regular expression (optional)')"
				:error="errors.pattern !== undefined"
				:helperText="errors.pattern ?? t('interspace', 'For example ^[A-Z]{2}-[0-9]{3}$ for AB-123')" />
			<NcCheckboxRadioSwitch v-model="required" type="switch">
				{{ type === 'checkbox' ? t('interspace', 'Must be checked') : t('interspace', 'Required') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-model="adminOnly" type="switch">
				{{ t('interspace', 'Only administrators see and change it') }}
			</NcCheckboxRadioSwitch>
			<NcTextField
				:modelValue="String(sortOrder)"
				type="number"
				:label="t('interspace', 'Position in forms')"
				@update:modelValue="(value) => sortOrder = Number(value) || 0" />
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
.attribute-editor {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding-block-end: calc(var(--default-grid-baseline) * 2);
}

.attribute-editor__row {
	display: flex;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline) * 3);
}

.attribute-editor__row > * {
	flex: 1 1 calc(var(--default-grid-baseline) * 45);
}
</style>
