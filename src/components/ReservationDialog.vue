<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { NcSelectUsersModel } from '@nextcloud/vue/components/NcSelectUsers'
import type { ChangeScope, Reservation, Resource, RuleViolation, Schedule } from '../api/types.ts'
import type { RepeatType, ReservationForm } from '../reservation/form.ts'

import { getDayNamesShort, getFirstDay, t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcChip from '@nextcloud/vue/components/NcChip'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcSelectUsers from '@nextcloud/vue/components/NcSelectUsers'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ScopePicker from './ScopePicker.vue'
import { api, ApiError } from '../api/client.ts'
import { failureText, violationText } from '../api/messages.ts'
import { fieldErrors, formOf, isEmail, newForm, toInput } from '../reservation/form.ts'
import { dateToWall, wallToDate } from '../utils/dates.ts'

type UserOption = NcSelectUsersModel & { id: string }

interface ResourceOption {
	id: number
	label: string
}

const props = defineProps<{
	schedule: Schedule
	/** resources of the schedule */
	resources: Resource[]
	/** the free slot to book, for a new reservation */
	slot?: { resourceId: number, start: string, end: string }
	/** the reservation to change */
	reservation?: Reservation
}>()

const emit = defineEmits<{
	saved: [reservation: Reservation]
	close: []
}>()

const form = ref<ReservationForm>(props.reservation
	? formOf(props.reservation, props.schedule.timezone)
	: newForm(props.slot?.resourceId ?? 0, props.slot?.start ?? '', props.slot?.end ?? '', props.schedule.timezone))
const scope = ref<ChangeScope>('this')
const saving = ref(false)
const errors = ref<Record<string, string>>({})
const violations = ref<RuleViolation[]>([])
const failure = ref<string | null>(null)
const guestEmail = ref('')
const guestError = ref('')
const userOptions = ref<UserOption[]>([])
const searching = ref(false)

const isEdit = computed(() => props.reservation !== undefined)
const isSeries = computed(() => (props.reservation?.occurrences ?? 1) > 1)
const dialogName = computed(() => isEdit.value ? t('interspace', 'Edit reservation') : t('interspace', 'New reservation'))

const resourceOptions = computed<ResourceOption[]>(() => props.resources
	.filter((resource) => (resource.access === 'book' && resource.status === 'available') || form.value.resourceIds.includes(resource.id))
	.map((resource) => ({ id: resource.id, label: resource.name })))
const selectedResources = computed<ResourceOption[]>({
	get: () => resourceOptions.value.filter((option) => form.value.resourceIds.includes(option.id)),
	set: (options) => {
		form.value.resourceIds = options.map((option) => option.id)
	},
})
const needsApproval = computed(() => props.resources.some((resource) => form.value.resourceIds.includes(resource.id) && resource.requiresApproval && !resource.isAdmin))

const knownNames = ref<Record<string, string>>({ ...(props.reservation?.displayNames ?? {}) })
const selectedParticipants = computed<UserOption[]>({
	get: () => form.value.participants.map((id) => userOption(id, knownNames.value[id] ?? id)),
	set: (options) => {
		for (const option of options) {
			knownNames.value[option.id] = option.displayName
		}
		form.value.participants = options.map((option) => option.id)
	},
})

const repeatOptions = computed<{ id: RepeatType, label: string }[]>(() => [
	{ id: 'none', label: t('interspace', 'Does not repeat') },
	{ id: 'daily', label: t('interspace', 'Daily') },
	{ id: 'weekly', label: t('interspace', 'Weekly') },
	{ id: 'monthly_by_day', label: t('interspace', 'Monthly on the same day') },
	{ id: 'monthly_by_weekday', label: t('interspace', 'Monthly on the same weekday') },
	{ id: 'yearly', label: t('interspace', 'Yearly') },
])
const selectedRepeat = computed({
	get: () => repeatOptions.value.find((option) => option.id === form.value.repeat.type) ?? repeatOptions.value[0],
	set: (option) => {
		form.value.repeat.type = option?.id ?? 'none'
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
 * @param id Nextcloud user ID
 * @param displayName name to show
 * @param subname secondary line, e.g. the email address
 */
function userOption(id: string, displayName: string, subname?: string): UserOption {
	return subname === undefined ? { id, user: id, displayName } : { id, user: id, displayName, subname }
}

/**
 * Search Nextcloud users for the participant picker.
 *
 * @param term what the user typed
 */
async function searchUsers(term: string): Promise<void> {
	if (term.trim() === '') {
		userOptions.value = []
		return
	}
	searching.value = true
	try {
		userOptions.value = (await api.searchUsers(term))
			.map((suggestion) => userOption(suggestion.id, suggestion.label, suggestion.subline || undefined))
	} catch {
		userOptions.value = []
	} finally {
		searching.value = false
	}
}

/**
 * Move the start and keep the duration.
 *
 * @param date the new start from the picker
 */
function setStart(date: Date | null): void {
	if (date === null) {
		return
	}
	const duration = Date.parse(`${form.value.end}:00Z`) - Date.parse(`${form.value.start}:00Z`)
	form.value.start = dateToWall(date)
	form.value.end = new Date(Date.parse(`${form.value.start}:00Z`) + duration).toISOString().slice(0, 16)
}

/**
 * @param date the new end from the picker
 */
function setEnd(date: Date | null): void {
	if (date !== null) {
		form.value.end = dateToWall(date)
	}
}

/**
 * @param date the last day of the repetition from the picker
 */
function setUntil(date: Date | null): void {
	if (date !== null) {
		form.value.repeat.until = dateToWall(date).slice(0, 10)
	}
}

/**
 * Add the entered email address as guest.
 */
function addGuest(): void {
	const email = guestEmail.value.trim().toLowerCase()
	if (!isEmail(email)) {
		guestError.value = t('interspace', 'Enter a valid email address')
		return
	}
	if (!form.value.guests.some((guest) => guest.email === email)) {
		form.value.guests.push({ email, name: null })
	}
	guestEmail.value = ''
	guestError.value = ''
}

/**
 * @param email address of the guest to remove
 */
function removeGuest(email: string): void {
	form.value.guests = form.value.guests.filter((guest) => guest.email !== email)
}

/**
 * Save the reservation and report problems next to the fields they concern.
 */
async function save(): Promise<void> {
	saving.value = true
	errors.value = {}
	violations.value = []
	failure.value = null
	try {
		const input = toInput(form.value, props.schedule.timezone)
		const saved = props.reservation
			? await api.updateReservation(props.reservation.id, isSeries.value ? scope.value : 'this', input)
			: await api.createReservation(input)
		emit('saved', saved)
	} catch (error) {
		if (error instanceof ApiError && (error.body?.errors?.length ?? 0) > 0) {
			errors.value = fieldErrors(error.body)
		} else if (error instanceof ApiError && (error.body?.violations?.length ?? 0) > 0) {
			violations.value = error.body?.violations ?? []
		} else {
			failure.value = failureText(error, t('interspace', 'Could not save the reservation'))
		}
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<NcDialog
		:name="dialogName"
		size="normal"
		isForm
		:open="true"
		@update:open="(open) => !open && emit('close')"
		@submit="save">
		<div class="reservation-dialog">
			<NcNoteCard v-if="violations.length > 0" type="error" :heading="t('interspace', 'This booking is not possible')">
				<ul class="reservation-dialog__violations">
					<li v-for="(violation, index) in violations" :key="index">
						{{ violationText(violation, resources, schedule.timezone) }}
					</li>
				</ul>
			</NcNoteCard>
			<NcNoteCard v-if="failure" type="error" :text="failure" />

			<NcTextField
				v-model="form.title"
				:label="t('interspace', 'Title')"
				:error="errors.title !== undefined"
				:helperText="errors.title ?? ''"
				required />

			<NcSelect
				v-model="selectedResources"
				:options="resourceOptions"
				:inputLabel="t('interspace', 'Resources')"
				multiple
				:clearable="false"
				keepOpen />
			<p v-if="errors.resourceIds" class="reservation-dialog__error">
				{{ errors.resourceIds }}
			</p>
			<NcNoteCard v-if="needsApproval" type="info" :text="t('interspace', 'An administrator has to approve this booking before it is confirmed.')" />

			<div class="reservation-dialog__row">
				<NcDateTimePickerNative
					:modelValue="wallToDate(form.start)"
					type="datetime-local"
					:label="t('interspace', 'Start')"
					@update:modelValue="setStart" />
				<NcDateTimePickerNative
					:modelValue="wallToDate(form.end)"
					type="datetime-local"
					:label="t('interspace', 'End')"
					@update:modelValue="setEnd" />
			</div>
			<p class="reservation-dialog__hint">
				{{ t('interspace', 'Times are in {timeZone}', { timeZone: schedule.timezone }) }}
			</p>
			<p v-if="errors.start ?? errors.end" class="reservation-dialog__error">
				{{ errors.start ?? errors.end }}
			</p>

			<fieldset class="reservation-dialog__group">
				<legend>{{ t('interspace', 'Repeat') }}</legend>
				<NcSelect
					v-model="selectedRepeat"
					:options="repeatOptions"
					:inputLabel="t('interspace', 'Repetition')"
					:clearable="false" />
				<template v-if="form.repeat.type !== 'none'">
					<NcTextField
						v-model.number="form.repeat.interval"
						type="number"
						min="1"
						:label="t('interspace', 'Every (interval)')" />
					<div
						v-if="form.repeat.type === 'weekly'"
						class="reservation-dialog__weekdays"
						role="group"
						:aria-label="t('interspace', 'Weekdays')">
						<NcCheckboxRadioSwitch
							v-for="day in weekdays"
							:key="day.iso"
							v-model="form.repeat.weekdays"
							:value="day.iso"
							type="checkbox">
							{{ day.label }}
						</NcCheckboxRadioSwitch>
					</div>
					<div class="reservation-dialog__row">
						<NcCheckboxRadioSwitch
							v-model="form.repeat.end"
							value="count"
							type="radio"
							name="repeat-end">
							{{ t('interspace', 'After a number of times') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							v-model="form.repeat.end"
							value="until"
							type="radio"
							name="repeat-end">
							{{ t('interspace', 'Until a date') }}
						</NcCheckboxRadioSwitch>
					</div>
					<NcTextField
						v-if="form.repeat.end === 'count'"
						v-model.number="form.repeat.count"
						type="number"
						min="1"
						:label="t('interspace', 'Number of occurrences')" />
					<NcDateTimePickerNative
						v-else
						:modelValue="wallToDate(`${form.repeat.until}T00:00`)"
						type="date"
						:label="t('interspace', 'Last day')"
						@update:modelValue="setUntil" />
				</template>
				<p v-if="errors.recurrence" class="reservation-dialog__error">
					{{ errors.recurrence }}
				</p>
			</fieldset>

			<NcTextArea
				v-model="form.description"
				:label="t('interspace', 'Description')"
				resize="vertical" />

			<NcSelectUsers
				v-model="selectedParticipants"
				:options="userOptions"
				:loading="searching"
				:inputLabel="t('interspace', 'Participants')"
				:placeholder="t('interspace', 'Search for people')"
				multiple
				keepOpen
				@search="searchUsers" />
			<p v-if="errors.participants" class="reservation-dialog__error">
				{{ errors.participants }}
			</p>

			<div class="reservation-dialog__guests">
				<NcTextField
					v-model="guestEmail"
					type="email"
					:label="t('interspace', 'Invite guests by email')"
					:error="guestError !== '' || errors.guests !== undefined"
					:helperText="guestError || (errors.guests ?? '')"
					showTrailingButton
					trailingButtonIcon="arrowEnd"
					:trailingButtonLabel="t('interspace', 'Add guest')"
					@keydown.enter.prevent="addGuest"
					@trailingButtonClick="addGuest" />
				<div v-if="form.guests.length > 0" class="reservation-dialog__chips">
					<NcChip
						v-for="guest in form.guests"
						:key="guest.email"
						:text="guest.name ?? guest.email"
						@close="removeGuest(guest.email)" />
				</div>
			</div>

			<ScopePicker v-if="isSeries" v-model="scope" />
		</div>

		<template #actions>
			<NcButton variant="tertiary" @click="emit('close')">
				{{ t('interspace', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" type="submit" :disabled="saving">
				{{ isEdit ? t('interspace', 'Save') : t('interspace', 'Book') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style scoped>
.reservation-dialog {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding-block-end: calc(var(--default-grid-baseline) * 2);
}

.reservation-dialog__row {
	display: flex;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline) * 3);
}

.reservation-dialog__row > * {
	flex: 1 1 calc(var(--default-grid-baseline) * 50);
}

.reservation-dialog__group {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	margin: 0;
	padding: 0;
	border: none;
}

.reservation-dialog__group legend {
	margin-block-end: var(--default-grid-baseline);
	font-weight: bold;
}

.reservation-dialog__weekdays,
.reservation-dialog__chips {
	display: flex;
	flex-wrap: wrap;
	gap: var(--default-grid-baseline);
}

.reservation-dialog__guests {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
}

.reservation-dialog__violations {
	margin: 0;
	padding-inline-start: calc(var(--default-grid-baseline) * 4);
	list-style: disc;
}

.reservation-dialog__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.reservation-dialog__error {
	margin: 0;
	color: var(--color-text-error, var(--color-error));
}
</style>
