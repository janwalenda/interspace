<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { RepeatForm, RepeatType } from '../reservation/form.ts'

import { getDayNamesShort, getFirstDay, t } from '@nextcloud/l10n'
import { computed } from 'vue'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { dateToWall, wallToDate } from '../utils/dates.ts'

/** the repetition of a reservation or blackout */
const repeat = defineModel<RepeatForm>({ required: true })

defineProps<{
	/** error message of the server for the recurrence */
	error?: string | undefined
}>()

const options = computed<{ id: RepeatType, label: string }[]>(() => [
	{ id: 'none', label: t('interspace', 'Does not repeat') },
	{ id: 'daily', label: t('interspace', 'Daily') },
	{ id: 'weekly', label: t('interspace', 'Weekly') },
	{ id: 'monthly_by_day', label: t('interspace', 'Monthly on the same day') },
	{ id: 'monthly_by_weekday', label: t('interspace', 'Monthly on the same weekday') },
	{ id: 'yearly', label: t('interspace', 'Yearly') },
])
const selected = computed({
	get: () => options.value.find((option) => option.id === repeat.value.type) ?? options.value[0],
	set: (option) => {
		repeat.value.type = option?.id ?? 'none'
	},
})
const weekdays = computed(() => {
	const names = getDayNamesShort()
	// ISO weekdays starting with the user's first day of the week (getFirstDay: 0 = Sunday).
	const first = getFirstDay() === 0 ? 7 : getFirstDay()
	return Array.from({ length: 7 }, (_, index) => {
		const iso = ((first - 1 + index) % 7) + 1
		return { iso, label: names[iso % 7] ?? String(iso) }
	})
})

/**
 * @param date the last day of the repetition from the picker
 */
function setUntil(date: Date | null): void {
	if (date !== null) {
		repeat.value.until = dateToWall(date).slice(0, 10)
	}
}
</script>

<template>
	<fieldset class="repeat-fields">
		<legend>{{ t('interspace', 'Repeat') }}</legend>
		<NcSelect
			v-model="selected"
			:options="options"
			:inputLabel="t('interspace', 'Repetition')"
			:clearable="false" />
		<template v-if="repeat.type !== 'none'">
			<NcTextField
				v-model.number="repeat.interval"
				type="number"
				min="1"
				:label="t('interspace', 'Every (interval)')" />
			<div
				v-if="repeat.type === 'weekly'"
				class="repeat-fields__weekdays"
				role="group"
				:aria-label="t('interspace', 'Weekdays')">
				<NcCheckboxRadioSwitch
					v-for="day in weekdays"
					:key="day.iso"
					v-model="repeat.weekdays"
					:value="day.iso"
					type="checkbox">
					{{ day.label }}
				</NcCheckboxRadioSwitch>
			</div>
			<div class="repeat-fields__row">
				<NcCheckboxRadioSwitch
					v-model="repeat.end"
					value="count"
					type="radio"
					name="repeat-end">
					{{ t('interspace', 'After a number of times') }}
				</NcCheckboxRadioSwitch>
				<NcCheckboxRadioSwitch
					v-model="repeat.end"
					value="until"
					type="radio"
					name="repeat-end">
					{{ t('interspace', 'Until a date') }}
				</NcCheckboxRadioSwitch>
			</div>
			<NcTextField
				v-if="repeat.end === 'count'"
				v-model.number="repeat.count"
				type="number"
				min="1"
				:label="t('interspace', 'Number of occurrences')" />
			<NcDateTimePickerNative
				v-else
				:modelValue="wallToDate(`${repeat.until}T00:00`)"
				type="date"
				:label="t('interspace', 'Last day')"
				@update:modelValue="setUntil" />
		</template>
		<p v-if="error" class="repeat-fields__error">
			{{ error }}
		</p>
	</fieldset>
</template>

<style scoped>
.repeat-fields {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	margin: 0;
	padding: 0;
	border: none;
}

.repeat-fields legend {
	margin-block-end: var(--default-grid-baseline);
	font-weight: bold;
}

.repeat-fields__weekdays,
.repeat-fields__row {
	display: flex;
	flex-wrap: wrap;
	gap: var(--default-grid-baseline);
}

.repeat-fields__error {
	margin: 0;
	color: var(--color-text-error, var(--color-error));
}
</style>
