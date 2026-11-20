<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Blackout, BlackoutConflict, BlackoutConflictMode, BlackoutInput, BlackoutResult } from '../../api/types.ts'
import type { RepeatForm } from '../../reservation/form.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import RepeatFields from '../RepeatFields.vue'
import { api, ApiError } from '../../api/client.ts'
import { failureText } from '../../api/messages.ts'
import { fieldErrors, recurrenceOf, repeatOf } from '../../reservation/form.ts'
import { useAdminStore } from '../../stores/admin.ts'
import { addDays, dateToWall, formatDateTimeRange, today, wallTime, wallToDate, zonedIso } from '../../utils/dates.ts'

interface Option {
	id: number
	label: string
}

const props = defineProps<{
	/** the blackout to change; a new one is created without it */
	blackout?: Blackout
}>()

const emit = defineEmits<{
	saved: [result: BlackoutResult]
	close: []
}>()

const DEFAULT_START_HOUR = 'T08:00'
const DEFAULT_END_HOUR = 'T18:00'

const admin = useAdminStore()
const scheduleId = ref(props.blackout?.scheduleId ?? admin.sortedSchedules[0]?.id ?? 0)
const timeZone = computed(() => admin.schedules.find((schedule) => schedule.id === scheduleId.value)?.timezone ?? 'UTC')
const tomorrow = addDays(today(timeZone.value), 1)
const title = ref(props.blackout?.title ?? '')
const resourceIds = ref<number[]>(props.blackout ? [...props.blackout.resourceIds] : [])
const start = ref(props.blackout ? wallTime(props.blackout.start, timeZone.value) : tomorrow + DEFAULT_START_HOUR)
const end = ref(props.blackout ? wallTime(props.blackout.end, timeZone.value) : tomorrow + DEFAULT_END_HOUR)
const repeat = ref<RepeatForm>(repeatOf(props.blackout?.recurrence ?? null, start.value))
/** covered reservations; null until they were checked for the current input */
const conflicts = ref<BlackoutConflict[] | null>(null)
const mode = ref<BlackoutConflictMode>('keep')
const errors = ref<Record<string, string>>({})
const failure = ref('')
const saving = ref(false)

const scheduleOptions = computed<Option[]>(() => admin.sortedSchedules.map((schedule) => ({ id: schedule.id, label: schedule.name })))
const schedule = computed<Option | null>({
	get: () => scheduleOptions.value.find((option) => option.id === scheduleId.value) ?? null,
	set: (option) => {
		scheduleId.value = option?.id ?? scheduleId.value
		resourceIds.value = []
	},
})
const resourceOptions = computed<Option[]>(() => admin.resourcesOf(scheduleId.value)
	.filter((resource) => resource.isAdmin)
	.map((resource) => ({ id: resource.id, label: resource.name })))
const selectedResources = computed<Option[]>({
	get: () => resourceOptions.value.filter((option) => resourceIds.value.includes(option.id)),
	set: (options) => {
		resourceIds.value = options.map((option) => option.id)
	},
})

// Every change needs a new look at the covered reservations.
watch([title, resourceIds, start, end, repeat], () => {
	conflicts.value = null
}, { deep: true })

/**
 * @param resourceId ID of a resource
 */
function resourceName(resourceId: number): string {
	return admin.resources.find((resource) => resource.id === resourceId)?.name ?? String(resourceId)
}

/**
 * The request body for the API.
 */
function input(): BlackoutInput {
	return {
		resourceIds: [...resourceIds.value],
		title: title.value.trim(),
		start: zonedIso(start.value, timeZone.value),
		end: zonedIso(end.value, timeZone.value),
		recurrence: recurrenceOf(repeat.value),
	}
}

/**
 * First show which reservations the blackout covers; save once they are known.
 */
async function submit(): Promise<void> {
	saving.value = true
	errors.value = {}
	failure.value = ''
	try {
		if (conflicts.value === null) {
			conflicts.value = await api.blackoutConflicts(input())
			if (conflicts.value.length > 0) {
				return
			}
		}
		const result = props.blackout
			? await api.updateBlackout(props.blackout.id, input(), mode.value)
			: await api.createBlackout(input(), mode.value)
		emit('saved', result)
	} catch (error) {
		conflicts.value = null
		if (error instanceof ApiError && (error.body?.errors?.length ?? 0) > 0) {
			errors.value = fieldErrors(error.body)
		} else {
			failure.value = failureText(error, t('interspace', 'Could not save the blackout'))
		}
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<NcDialog
		:name="blackout ? t('interspace', 'Edit blackout') : t('interspace', 'New blackout')"
		size="normal"
		isForm
		:open="true"
		@update:open="(open) => !open && emit('close')"
		@submit="submit">
		<div class="blackout-editor">
			<NcNoteCard v-if="failure" type="error" :text="failure" />
			<NcTextField
				v-model="title"
				:label="t('interspace', 'Reason, e.g. maintenance')"
				:error="errors.title !== undefined"
				:helperText="errors.title ?? ''"
				required />
			<NcSelect
				v-model="schedule"
				:options="scheduleOptions"
				:inputLabel="t('interspace', 'Schedule')"
				:clearable="false" />
			<NcSelect
				v-model="selectedResources"
				:options="resourceOptions"
				:inputLabel="t('interspace', 'Resources')"
				multiple
				keepOpen />
			<p v-if="errors.resourceIds" class="blackout-editor__error">
				{{ errors.resourceIds }}
			</p>
			<div class="blackout-editor__row">
				<NcDateTimePickerNative
					:modelValue="wallToDate(start)"
					type="datetime-local"
					:label="t('interspace', 'Start')"
					@update:modelValue="(date) => date && (start = dateToWall(date))" />
				<NcDateTimePickerNative
					:modelValue="wallToDate(end)"
					type="datetime-local"
					:label="t('interspace', 'End')"
					@update:modelValue="(date) => date && (end = dateToWall(date))" />
			</div>
			<p class="blackout-editor__hint">
				{{ t('interspace', 'Times are in {timeZone}', { timeZone }) }}
			</p>
			<p v-if="errors.start ?? errors.end" class="blackout-editor__error">
				{{ errors.start ?? errors.end }}
			</p>
			<RepeatFields v-model="repeat" :error="errors.recurrence" />

			<template v-if="conflicts !== null && conflicts.length > 0">
				<NcNoteCard type="warning" :heading="t('interspace', 'Existing reservations in this time')">
					<ul class="blackout-editor__conflicts">
						<li v-for="conflict in conflicts" :key="conflict.reservationId">
							<strong>{{ conflict.title }}</strong>
							{{ formatDateTimeRange(conflict.start, conflict.end, timeZone) }},
							{{ conflict.resourceIds.map(resourceName).join(', ') }}
						</li>
					</ul>
				</NcNoteCard>
				<fieldset class="blackout-editor__mode">
					<legend>{{ t('interspace', 'What happens to them?') }}</legend>
					<NcCheckboxRadioSwitch
						v-model="mode"
						value="keep"
						type="radio"
						name="blackout-conflicts">
						{{ t('interspace', 'Keep them') }}
					</NcCheckboxRadioSwitch>
					<NcCheckboxRadioSwitch
						v-model="mode"
						value="cancel"
						type="radio"
						name="blackout-conflicts">
						{{ t('interspace', 'Cancel them and notify everybody involved') }}
					</NcCheckboxRadioSwitch>
				</fieldset>
			</template>
		</div>

		<template #actions>
			<NcButton variant="tertiary" @click="emit('close')">
				{{ t('interspace', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" type="submit" :disabled="saving">
				{{ conflicts === null ? t('interspace', 'Continue') : t('interspace', 'Save') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style scoped>
.blackout-editor {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding-block-end: calc(var(--default-grid-baseline) * 2);
}

.blackout-editor__row {
	display: flex;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline) * 3);
}

.blackout-editor__row > * {
	flex: 1 1 calc(var(--default-grid-baseline) * 50);
}

.blackout-editor__conflicts {
	margin: 0;
	padding-inline-start: calc(var(--default-grid-baseline) * 4);
	list-style: disc;
}

.blackout-editor__mode {
	margin: 0;
	padding: 0;
	border: none;
}

.blackout-editor__mode legend {
	margin-block-end: var(--default-grid-baseline);
	font-weight: bold;
}

.blackout-editor__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.blackout-editor__error {
	margin: 0;
	color: var(--color-text-error, var(--color-error));
}
</style>
