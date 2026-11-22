<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Quota, QuotaPeriod, QuotaUnit } from '../../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import GroupPicker from './GroupPicker.vue'
import { ApiError } from '../../api/client.ts'
import { failureText } from '../../api/messages.ts'
import { fieldErrors } from '../../reservation/form.ts'
import { useAdminStore } from '../../stores/admin.ts'

interface Option<T> {
	id: T
	label: string
}

const props = defineProps<{
	/** the quota to change; a new one is created without it */
	quota?: Quota
}>()

const emit = defineEmits<{
	close: []
}>()

/** Where a quota applies: everywhere, in a schedule or for a resource. */
type Scope = 'all' | `schedule:${number}` | `resource:${number}`

const admin = useAdminStore()
const unit = ref<QuotaUnit>(props.quota?.unit ?? 'hours')
const amount = ref<number | string>(props.quota?.amount ?? 8)
const period = ref<QuotaPeriod>(props.quota?.period ?? 'week')
const groups = ref<string[]>(props.quota?.groupId ? [props.quota.groupId] : [])
const scope = ref<Scope>(props.quota?.resourceId
	? `resource:${props.quota.resourceId}`
	: props.quota?.scheduleId ? `schedule:${props.quota.scheduleId}` : 'all')
const errors = ref<Record<string, string>>({})
const failure = ref('')
const saving = ref(false)

const unitOptions = computed<Option<QuotaUnit>[]>(() => [
	{ id: 'hours', label: t('interspace', 'Hours') },
	{ id: 'reservations', label: t('interspace', 'Reservations') },
])
const periodOptions = computed<Option<QuotaPeriod>[]>(() => [
	{ id: 'day', label: t('interspace', 'Per day') },
	{ id: 'week', label: t('interspace', 'Per week') },
	{ id: 'month', label: t('interspace', 'Per month') },
	{ id: 'year', label: t('interspace', 'Per year') },
])
const scopeOptions = computed<Option<Scope>[]>(() => [
	{ id: 'all', label: t('interspace', 'All resources') },
	...admin.sortedSchedules.flatMap((schedule) => [
		{ id: `schedule:${schedule.id}` as const, label: t('interspace', 'All resources of {schedule}', { schedule: schedule.name }) },
		...admin.resourcesOf(schedule.id).map((resource) => ({ id: `resource:${resource.id}` as const, label: `${resource.name} (${schedule.name})` })),
	]),
])

/**
 * Two-way binding of a select to a value.
 *
 * @param options the choices
 * @param value the bound value
 * @param value.value the current choice
 */
function selection<T>(options: () => Option<T>[], value: { value: T }) {
	return computed<Option<T> | undefined>({
		get: () => options().find((option) => option.id === value.value),
		set: (option) => {
			if (option) {
				value.value = option.id
			}
		},
	})
}

const selectedUnit = selection(() => unitOptions.value, unit)
const selectedPeriod = selection(() => periodOptions.value, period)
const selectedScope = selection(() => scopeOptions.value, scope)
// A quota applies to one group; picking another one replaces it.
const group = computed<string[]>({
	get: () => groups.value,
	set: (ids) => {
		groups.value = ids.slice(-1)
	},
})

/**
 * Save the quota.
 */
async function save(): Promise<void> {
	saving.value = true
	errors.value = {}
	failure.value = ''
	const [kind, id] = scope.value.split(':')
	try {
		await admin.saveQuota(props.quota?.id ?? null, {
			unit: unit.value,
			amount: Number(amount.value),
			period: period.value,
			groupId: groups.value[0] ?? null,
			scheduleId: kind === 'schedule' ? Number(id) : null,
			resourceId: kind === 'resource' ? Number(id) : null,
		})
		emit('close')
	} catch (error) {
		if (error instanceof ApiError && (error.body?.errors?.length ?? 0) > 0) {
			errors.value = fieldErrors(error.body)
		} else {
			failure.value = failureText(error, t('interspace', 'Could not save the quota'))
		}
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<NcDialog
		:name="quota ? t('interspace', 'Edit quota') : t('interspace', 'New quota')"
		isForm
		:open="true"
		@update:open="(open) => !open && emit('close')"
		@submit="save">
		<div class="quota-editor">
			<NcNoteCard v-if="failure" type="error" :text="failure" />
			<div class="quota-editor__row">
				<NcTextField
					v-model="amount"
					type="number"
					min="1"
					:label="t('interspace', 'At most')"
					:error="errors.amount !== undefined"
					:helperText="errors.amount ?? ''" />
				<NcSelect
					v-model="selectedUnit"
					:options="unitOptions"
					:inputLabel="t('interspace', 'Unit')"
					:clearable="false" />
				<NcSelect
					v-model="selectedPeriod"
					:options="periodOptions"
					:inputLabel="t('interspace', 'Period')"
					:clearable="false" />
			</div>
			<NcSelect
				v-model="selectedScope"
				:options="scopeOptions"
				:inputLabel="t('interspace', 'Counts bookings of')"
				:clearable="false" />
			<GroupPicker v-model="group" :label="t('interspace', 'Only for members of this group')" />
			<p class="quota-editor__hint">
				{{ t('interspace', 'Without a group the quota applies to everybody. Administrators of the booked resources are not limited.') }}
			</p>
			<p v-if="errors.groupId ?? errors.scheduleId ?? errors.resourceId" class="quota-editor__error">
				{{ errors.groupId ?? errors.scheduleId ?? errors.resourceId }}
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
.quota-editor {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding-block-end: calc(var(--default-grid-baseline) * 2);
}

.quota-editor__row {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: calc(var(--default-grid-baseline) * 3);
}

.quota-editor__row > * {
	flex: 1 1 calc(var(--default-grid-baseline) * 35);
}

.quota-editor__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.quota-editor__error {
	margin: 0;
	color: var(--color-text-error, var(--color-error));
}
</style>
