<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Admins, ScheduleDetails, ScheduleInput, Slot } from '../../api/types.ts'

import { mdiDelete, mdiPlus } from '@mdi/js'
import { getDayNames, t } from '@nextcloud/l10n'
import { computed, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import NcTimezonePicker from '@nextcloud/vue/components/NcTimezonePicker'
import AdminPicker from './AdminPicker.vue'
import { generateSlots, MINUTES_PER_DAY, newSchedule, scheduleInputOf, sortSlots } from '../../admin/forms.ts'
import { api, ApiError } from '../../api/client.ts'
import { failureText } from '../../api/messages.ts'
import { fieldErrors } from '../../reservation/form.ts'
import { useAdminStore } from '../../stores/admin.ts'

const props = defineProps<{
	/** the schedule to change; a new one is created without it */
	schedule?: ScheduleDetails
	/** area of a new schedule */
	areaId?: number | null
}>()

const emit = defineEmits<{
	close: []
}>()

const MINUTES_PER_HOUR = 60
const DEFAULT_FROM = 8 * MINUTES_PER_HOUR
const DEFAULT_TO = 18 * MINUTES_PER_HOUR

const admin = useAdminStore()
const form = ref<ScheduleInput>(props.schedule
	? scheduleInputOf(props.schedule)
	: newSchedule(Intl.DateTimeFormat().resolvedOptions().timeZone, props.areaId ?? null))
const admins = ref<Admins>({ groups: [], users: [] })
const generator = ref({ from: DEFAULT_FROM, to: DEFAULT_TO, length: MINUTES_PER_HOUR })
const errors = ref<Record<string, string>>({})
const failure = ref('')
const saving = ref(false)

const weekdayOptions = computed(() => {
	const names = getDayNames()
	return [
		{ id: 0, label: t('interspace', 'Every day') },
		...[1, 2, 3, 4, 5, 6, 7].map((iso) => ({ id: iso, label: names[iso % 7] ?? String(iso) })),
	]
})
const weekStartOptions = computed(() => weekdayOptions.value.slice(1))

interface AreaOption {
	id: number | null
	label: string
}

/** whether the user may take the schedule out of its current area */
const canMove = computed(() => admin.maySetUpIn(props.schedule?.areaId ?? props.areaId ?? null))
const areaOptions = computed<AreaOption[]>(() => {
	const options: AreaOption[] = admin.areas
		.filter((area) => area.canEdit)
		.map((area) => ({ id: area.id, label: area.name }))
	if (admin.isAppAdmin) {
		options.unshift({ id: null, label: t('interspace', 'No area') })
	}
	const current = form.value.areaId
	if (!options.some((candidate) => candidate.id === current)) {
		// Keep showing an area the user cannot choose.
		const label = current === null ? t('interspace', 'No area') : admin.areas.find((area) => area.id === current)?.name ?? t('interspace', 'Another area')
		options.push({ id: current, label })
	}
	return options
})
const area = computed({
	get: () => areaOptions.value.find((candidate) => candidate.id === form.value.areaId),
	set: (picked) => {
		form.value.areaId = picked?.id ?? null
	},
})
const weekStart = computed({
	get: () => weekStartOptions.value.find((option) => option.id === form.value.weekStart),
	set: (option) => {
		form.value.weekStart = option?.id ?? 1
	},
})

onMounted(async () => {
	if (props.schedule) {
		try {
			const current = await api.admins('schedule', props.schedule.id)
			admins.value = { groups: current.groups, users: current.users }
		} catch {
			admins.value = { groups: [], users: [] }
		}
	}
})

/**
 * A Date for the native time picker.
 *
 * @param minutes minutes after midnight
 */
function timeOf(minutes: number): Date {
	return new Date(2000, 0, 1, Math.floor(minutes / MINUTES_PER_HOUR) % 24, minutes % MINUTES_PER_HOUR)
}

/**
 * Minutes after midnight of a time from the picker.
 *
 * @param date the picked time
 * @param isEnd whether midnight means the end of the day
 */
function minutesOf(date: Date, isEnd: boolean): number {
	const minutes = date.getHours() * MINUTES_PER_HOUR + date.getMinutes()
	return isEnd && minutes === 0 ? MINUTES_PER_DAY : minutes
}

/**
 * @param slot the slot to change
 * @param field start or end
 * @param date the picked time
 */
function setTime(slot: Slot, field: 'startMinute' | 'endMinute', date: Date | null): void {
	if (date !== null) {
		slot[field] = minutesOf(date, field === 'endMinute')
	}
}

/**
 * Replace all slots with evenly sized ones.
 */
function generate(): void {
	form.value.slots = generateSlots(generator.value.from, generator.value.to, Number(generator.value.length))
}

/**
 * Add a slot after the last one.
 */
function addSlot(): void {
	const last = form.value.slots.at(-1)
	const start = Math.min(last?.endMinute ?? DEFAULT_FROM, MINUTES_PER_DAY - MINUTES_PER_HOUR)
	form.value.slots.push({ weekday: null, startMinute: start, endMinute: start + MINUTES_PER_HOUR, bookable: true, label: null })
}

/**
 * @param index position of the slot to remove
 */
function removeSlot(index: number): void {
	form.value.slots.splice(index, 1)
}

/**
 * Save the schedule and, for existing ones, its administrators.
 */
async function save(): Promise<void> {
	saving.value = true
	errors.value = {}
	failure.value = ''
	try {
		const description = form.value.description?.trim() ?? ''
		const saved = await admin.saveSchedule(props.schedule?.id ?? null, {
			...form.value,
			name: form.value.name.trim(),
			description: description === '' ? null : description,
			daysVisible: Number(form.value.daysVisible),
			slots: sortSlots(form.value.slots),
		})
		if (props.schedule || admins.value.groups.length > 0 || admins.value.users.length > 0) {
			await admin.saveAdmins('schedule', saved.id, admins.value)
		}
		emit('close')
	} catch (error) {
		if (error instanceof ApiError && (error.body?.errors?.length ?? 0) > 0) {
			errors.value = fieldErrors(error.body)
		} else {
			failure.value = failureText(error, t('interspace', 'Could not save the schedule'))
		}
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<NcDialog
		:name="schedule ? t('interspace', 'Edit schedule') : t('interspace', 'New schedule')"
		size="large"
		isForm
		:open="true"
		@update:open="(open) => !open && emit('close')"
		@submit="save">
		<div class="schedule-editor">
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
				v-if="admin.areas.length > 0 || form.areaId !== null"
				v-model="area"
				:options="areaOptions"
				:inputLabel="t('interspace', 'Area')"
				:disabled="!canMove"
				:clearable="false" />
			<p v-if="errors.areaId" class="schedule-editor__error">
				{{ errors.areaId }}
			</p>
			<div class="schedule-editor__row">
				<div>
					<label class="schedule-editor__label" for="schedule-timezone">{{ t('interspace', 'Time zone') }}</label>
					<NcTimezonePicker v-model="form.timezone" uid="schedule-timezone" />
					<p v-if="errors.timezone" class="schedule-editor__error">
						{{ errors.timezone }}
					</p>
				</div>
				<NcSelect
					v-model="weekStart"
					:options="weekStartOptions"
					:inputLabel="t('interspace', 'First day of the week')"
					:clearable="false" />
				<NcTextField
					v-model.number="form.daysVisible"
					type="number"
					min="1"
					max="7"
					:label="t('interspace', 'Days shown at once')"
					:error="errors.daysVisible !== undefined"
					:helperText="errors.daysVisible ?? ''" />
			</div>

			<fieldset class="schedule-editor__slots">
				<legend>{{ t('interspace', 'Time slots') }}</legend>
				<p class="schedule-editor__hint">
					{{ t('interspace', 'Reservations start and end at slot boundaries. Slots that are not bookable, such as a lunch break, are shown but cannot be booked.') }}
				</p>
				<div class="schedule-editor__generator">
					<NcDateTimePickerNative
						:modelValue="timeOf(generator.from)"
						type="time"
						:label="t('interspace', 'From')"
						@update:modelValue="(date) => date && (generator.from = minutesOf(date, false))" />
					<NcDateTimePickerNative
						:modelValue="timeOf(generator.to)"
						type="time"
						:label="t('interspace', 'Until')"
						@update:modelValue="(date) => date && (generator.to = minutesOf(date, true))" />
					<NcTextField
						v-model.number="generator.length"
						type="number"
						min="5"
						:label="t('interspace', 'Slot length (minutes)')" />
					<NcButton variant="secondary" @click="generate">
						{{ t('interspace', 'Create slots') }}
					</NcButton>
				</div>

				<p v-if="errors.slots" class="schedule-editor__error">
					{{ errors.slots }}
				</p>
				<table class="schedule-editor__table">
					<thead>
						<tr>
							<th>{{ t('interspace', 'Day') }}</th>
							<th>{{ t('interspace', 'Start') }}</th>
							<th>{{ t('interspace', 'End') }}</th>
							<th>{{ t('interspace', 'Label') }}</th>
							<th>{{ t('interspace', 'Bookable') }}</th>
							<th><span class="hidden-visually">{{ t('interspace', 'Actions') }}</span></th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="(slot, index) in form.slots" :key="index">
							<td>
								<NcSelect
									:modelValue="weekdayOptions.find((option) => option.id === (slot.weekday ?? 0))"
									:options="weekdayOptions"
									:inputLabel="t('interspace', 'Day of slot {number}', { number: index + 1 })"
									labelOutside
									:clearable="false"
									@update:modelValue="(option) => slot.weekday = option && option.id > 0 ? option.id : null" />
							</td>
							<td>
								<NcDateTimePickerNative
									:modelValue="timeOf(slot.startMinute)"
									type="time"
									:label="t('interspace', 'Start of slot {number}', { number: index + 1 })"
									hideLabel
									@update:modelValue="(date) => setTime(slot, 'startMinute', date)" />
							</td>
							<td>
								<NcDateTimePickerNative
									:modelValue="timeOf(slot.endMinute)"
									type="time"
									:label="t('interspace', 'End of slot {number}', { number: index + 1 })"
									hideLabel
									@update:modelValue="(date) => setTime(slot, 'endMinute', date)" />
							</td>
							<td>
								<NcTextField
									:modelValue="slot.label ?? ''"
									:label="t('interspace', 'Label of slot {number}', { number: index + 1 })"
									labelOutside
									@update:modelValue="(label) => slot.label = String(label).trim() === '' ? null : String(label)" />
							</td>
							<td>
								<NcCheckboxRadioSwitch v-model="slot.bookable" type="switch" :aria-label="t('interspace', 'Slot {number} is bookable', { number: index + 1 })" />
							</td>
							<td>
								<NcButton variant="tertiary" :aria-label="t('interspace', 'Remove slot {number}', { number: index + 1 })" @click="removeSlot(index)">
									<template #icon>
										<NcIconSvgWrapper :path="mdiDelete" />
									</template>
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
				<NcButton variant="tertiary" @click="addSlot">
					<template #icon>
						<NcIconSvgWrapper :path="mdiPlus" />
					</template>
					{{ t('interspace', 'Add slot') }}
				</NcButton>
			</fieldset>

			<AdminPicker v-model="admins" :label="t('interspace', 'People and groups who administer this schedule and its resources')" />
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
.schedule-editor {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding-block-end: calc(var(--default-grid-baseline) * 2);
}

.schedule-editor__row,
.schedule-editor__generator {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: calc(var(--default-grid-baseline) * 3);
}

.schedule-editor__row > *,
.schedule-editor__generator > * {
	flex: 1 1 calc(var(--default-grid-baseline) * 40);
}

.schedule-editor__generator > button {
	flex: 0 0 auto;
}

.schedule-editor__slots {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	margin: 0;
	padding: 0;
	border: none;
}

.schedule-editor__slots legend {
	margin-block-end: var(--default-grid-baseline);
	font-weight: bold;
}

.schedule-editor__label {
	display: block;
	margin-block-end: var(--default-grid-baseline);
}

.schedule-editor__table {
	width: 100%;
	border-collapse: collapse;
}

.schedule-editor__table th {
	padding: var(--default-grid-baseline);
	color: var(--color-text-maxcontrast);
	font-weight: normal;
	text-align: start;
}

.schedule-editor__table td {
	padding: var(--default-grid-baseline);
	vertical-align: middle;
}

.schedule-editor__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.schedule-editor__error {
	margin: 0;
	color: var(--color-text-error, var(--color-error));
}
</style>
