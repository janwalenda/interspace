<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Accessory, AccessoryResource } from '../../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { ApiError } from '../../api/client.ts'
import { failureText } from '../../api/messages.ts'
import { fieldErrors } from '../../reservation/form.ts'
import { useAdminStore } from '../../stores/admin.ts'

interface Option {
	id: number
	label: string
}

const props = defineProps<{
	/** the accessory to change; a new one is created without it */
	accessory?: Accessory
}>()

const emit = defineEmits<{
	close: []
}>()

const admin = useAdminStore()
const name = ref(props.accessory?.name ?? '')
const description = ref(props.accessory?.description ?? '')
const limited = ref(props.accessory ? props.accessory.quantity !== null : true)
const quantity = ref(props.accessory?.quantity ?? 1)
const bindings = ref<AccessoryResource[]>(props.accessory?.resources.map((binding) => ({ ...binding })) ?? [])
const errors = ref<Record<string, string>>({})
const failure = ref('')
const saving = ref(false)

const resourceOptions = computed<Option[]>(() => admin.sortedSchedules.flatMap((schedule) => admin.resourcesOf(schedule.id)
	.map((resource) => ({ id: resource.id, label: t('interspace', '{resource} ({schedule})', { resource: resource.name, schedule: schedule.name }) }))))
const selectedResources = computed<Option[]>({
	get: () => resourceOptions.value.filter((option) => bindings.value.some((binding) => binding.resourceId === option.id)),
	set: (options) => {
		bindings.value = options.map((option) => bindings.value.find((binding) => binding.resourceId === option.id)
			?? { resourceId: option.id, minQuantity: null, maxQuantity: null })
	},
})

/**
 * @param resourceId ID of the resource
 */
function resourceName(resourceId: number): string {
	return resourceOptions.value.find((option) => option.id === resourceId)?.label ?? String(resourceId)
}

/**
 * An optional number from a text field; empty means no limit.
 *
 * @param value the entered text
 */
function optionalNumber(value: string | number): number | null {
	return value === '' ? null : Number(value)
}

/**
 * Save the accessory and close the dialog.
 */
async function save(): Promise<void> {
	saving.value = true
	errors.value = {}
	failure.value = ''
	try {
		const trimmed = description.value.trim()
		await admin.saveAccessory(props.accessory?.id ?? null, {
			name: name.value.trim(),
			description: trimmed === '' ? null : trimmed,
			quantity: limited.value ? quantity.value : null,
			resources: bindings.value.map((binding) => ({ ...binding })),
		})
		emit('close')
	} catch (error) {
		if (error instanceof ApiError && (error.body?.errors?.length ?? 0) > 0) {
			errors.value = fieldErrors(error.body)
		} else {
			failure.value = failureText(error, t('interspace', 'Could not save the accessory'))
		}
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<NcDialog
		:name="accessory ? t('interspace', 'Edit accessory') : t('interspace', 'New accessory')"
		size="normal"
		isForm
		:open="true"
		@update:open="(open) => !open && emit('close')"
		@submit="save">
		<div class="accessory-editor">
			<NcNoteCard v-if="failure" type="error" :text="failure" />
			<NcTextField
				v-model="name"
				:label="t('interspace', 'Name, e.g. projector')"
				:error="errors.name !== undefined"
				:helperText="errors.name ?? ''"
				required />
			<NcTextField v-model="description" :label="t('interspace', 'Description')" />
			<NcCheckboxRadioSwitch v-model="limited" type="switch">
				{{ t('interspace', 'Limited number in stock') }}
			</NcCheckboxRadioSwitch>
			<NcTextField
				v-if="limited"
				:modelValue="String(quantity)"
				type="number"
				min="0"
				:label="t('interspace', 'Number in stock')"
				:error="errors.quantity !== undefined"
				:helperText="errors.quantity ?? ''"
				@update:modelValue="(value) => quantity = Number(value)" />

			<fieldset class="accessory-editor__group">
				<legend>{{ t('interspace', 'Resources') }}</legend>
				<p class="accessory-editor__hint">
					{{ t('interspace', 'Without resources, the accessory can be booked with every resource.') }}
				</p>
				<NcSelect
					v-model="selectedResources"
					:options="resourceOptions"
					:inputLabel="t('interspace', 'Only with these resources')"
					multiple
					keepOpen />
				<div v-for="binding in bindings" :key="binding.resourceId" class="accessory-editor__binding">
					<span class="accessory-editor__resource">{{ resourceName(binding.resourceId) }}</span>
					<NcTextField
						:modelValue="binding.minQuantity === null ? '' : String(binding.minQuantity)"
						type="number"
						min="0"
						:label="t('interspace', 'At least')"
						@update:modelValue="(value) => binding.minQuantity = optionalNumber(value)" />
					<NcTextField
						:modelValue="binding.maxQuantity === null ? '' : String(binding.maxQuantity)"
						type="number"
						min="1"
						:label="t('interspace', 'At most')"
						@update:modelValue="(value) => binding.maxQuantity = optionalNumber(value)" />
				</div>
				<p v-if="bindings.length > 0" class="accessory-editor__hint">
					{{ t('interspace', 'Limits per reservation; leave a field empty for no limit.') }}
				</p>
				<p v-if="errors.resources" class="accessory-editor__error">
					{{ errors.resources }}
				</p>
			</fieldset>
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
.accessory-editor {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding-block-end: calc(var(--default-grid-baseline) * 2);
}

.accessory-editor__group {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	margin: 0;
	padding: 0;
	border: none;
}

.accessory-editor__group legend {
	margin-block-end: var(--default-grid-baseline);
	font-weight: bold;
}

.accessory-editor__binding {
	display: grid;
	grid-template-columns: 2fr 1fr 1fr;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
}

.accessory-editor__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.accessory-editor__error {
	margin: 0;
	color: var(--color-text-error, var(--color-error));
}
</style>
