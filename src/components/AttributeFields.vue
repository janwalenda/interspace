<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Attribute, AttributeValues } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'

const values = defineModel<AttributeValues>({ required: true })

const props = defineProps<{
	/** the attributes to show, in display order */
	attributes: Attribute[]
	/** error messages keyed by attribute ID */
	errors?: Record<number, string>
}>()

/**
 * @param attribute the attribute
 */
function label(attribute: Attribute): string {
	return attribute.required ? t('interspace', '{label} (required)', { label: attribute.label }) : attribute.label
}

/**
 * @param attribute the attribute
 */
function text(attribute: Attribute): string {
	const value = values.value[attribute.id]
	return typeof value === 'string' ? value : ''
}

/**
 * @param attribute the attribute
 * @param value the new value
 */
function set(attribute: Attribute, value: string | boolean | null): void {
	values.value = { ...values.value, [attribute.id]: value }
}

/**
 * A stored date (YYYY-MM-DD) as local midnight for the date picker.
 *
 * @param attribute a date attribute
 */
function date(attribute: Attribute): Date | null {
	const value = text(attribute)
	return value === '' ? null : new Date(`${value}T00:00:00`)
}

/**
 * @param attribute a date attribute
 * @param picked the picked day, or null when cleared
 */
function setDate(attribute: Attribute, picked: Date | null): void {
	const pad = (value: number): string => String(value).padStart(2, '0')
	set(attribute, picked === null ? null : `${picked.getFullYear()}-${pad(picked.getMonth() + 1)}-${pad(picked.getDate())}`)
}

/**
 * @param attribute the attribute
 */
function error(attribute: Attribute): string {
	return props.errors?.[attribute.id] ?? ''
}
</script>

<template>
	<div v-if="attributes.length > 0" class="attribute-fields">
		<template v-for="attribute in attributes" :key="attribute.id">
			<div v-if="attribute.type === 'checkbox'" class="attribute-fields__checkbox">
				<NcCheckboxRadioSwitch
					:modelValue="values[attribute.id] === true"
					@update:modelValue="(checked: boolean) => set(attribute, checked)">
					{{ label(attribute) }}
				</NcCheckboxRadioSwitch>
				<p v-if="error(attribute)" class="attribute-fields__error">
					{{ error(attribute) }}
				</p>
			</div>
			<div v-else-if="attribute.type === 'select'" class="attribute-fields__field">
				<NcSelect
					:modelValue="text(attribute) || null"
					:options="attribute.options"
					:inputLabel="label(attribute)"
					:placeholder="t('interspace', 'None')"
					@update:modelValue="(option: string | null) => set(attribute, option)" />
				<p v-if="error(attribute)" class="attribute-fields__error">
					{{ error(attribute) }}
				</p>
			</div>
			<div v-else-if="attribute.type === 'date'" class="attribute-fields__field">
				<NcDateTimePickerNative
					:modelValue="date(attribute)"
					type="date"
					:label="label(attribute)"
					@update:modelValue="(picked) => setDate(attribute, picked)" />
				<p v-if="error(attribute)" class="attribute-fields__error">
					{{ error(attribute) }}
				</p>
			</div>
			<NcTextArea
				v-else-if="attribute.type === 'multiline'"
				:modelValue="text(attribute)"
				:label="label(attribute)"
				:error="error(attribute) !== ''"
				:helperText="error(attribute)"
				resize="vertical"
				@update:modelValue="(value) => set(attribute, value)" />
			<NcTextField
				v-else
				:modelValue="text(attribute)"
				:label="label(attribute)"
				:error="error(attribute) !== ''"
				:helperText="error(attribute)"
				@update:modelValue="(value) => set(attribute, String(value))" />
		</template>
	</div>
</template>

<style scoped>
.attribute-fields {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
}

/* Like direct children of the form, selects and date pickers use the full width. */
.attribute-fields__field {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
}

.attribute-fields__error {
	margin: 0;
	color: var(--color-text-error, var(--color-error));
}
</style>
