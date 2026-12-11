<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { NcSelectUsersModel } from '@nextcloud/vue/components/NcSelectUsers'
import type { Accessory, Attribute, ChangeScope, Reservation, ReservationInput, Resource, RuleViolation, Schedule } from '../api/types.ts'
import type { ReservationForm } from '../reservation/form.ts'
import type { ReminderOption } from '../reservation/reminders.ts'

import { showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcChip from '@nextcloud/vue/components/NcChip'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcSelectUsers from '@nextcloud/vue/components/NcSelectUsers'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AttributeFields from './AttributeFields.vue'
import RepeatFields from './RepeatFields.vue'
import ScopePicker from './ScopePicker.vue'
import { api, ApiError } from '../api/client.ts'
import { failureText, violationText } from '../api/messages.ts'
import { attributeErrors, attributesFor } from '../attributes.ts'
import { offeredAccessories, quantityLimits, withRequiredQuantities } from '../reservation/accessories.ts'
import { fieldErrors, formOf, isEmail, newForm, toInput } from '../reservation/form.ts'
import { BEFORE_END, BEFORE_START, reminderOptions } from '../reservation/reminders.ts'
import { conflictingResourceIds, joinWaitlist } from '../reservation/waitlist.ts'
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
	/** all accessories */
	accessories?: Accessory[]
	/** all custom attributes */
	attributes?: Attribute[]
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
const fieldErrorsByAttribute = ref<Record<number, string>>({})
const violations = ref<RuleViolation[]>([])
const failure = ref<string | null>(null)
/** the booked time a new single reservation failed on, to wait for instead */
const waitFor = ref<{ resourceIds: number[], start: string, end: string } | null>(null)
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
const allAccessories = computed(() => props.accessories ?? [])
const accessoryFields = computed(() => offeredAccessories(allAccessories.value, form.value.resourceIds)
	.map((accessory) => ({ accessory, limits: quantityLimits(accessory, form.value.resourceIds) })))

// Resources may require a minimum number of an accessory; preselect it.
watch(() => form.value.resourceIds, (resourceIds) => {
	form.value.accessories = withRequiredQuantities(form.value.accessories, allAccessories.value, resourceIds)
}, { immediate: !props.reservation })

/**
 * @param id ID of the accessory
 * @param value the entered quantity
 */
function setQuantity(id: number, value: string | number): void {
	const quantity = Number(value)
	form.value.accessories = { ...form.value.accessories, [id]: Number.isInteger(quantity) && quantity > 0 ? quantity : 0 }
}

/**
 * The limits of an accessory as a hint below its field.
 *
 * @param accessory the accessory
 * @param limits what the selected resources allow
 * @param limits.min required quantity
 * @param limits.max largest quantity, or null
 */
function accessoryHint(accessory: Accessory, limits: { min: number, max: number | null }): string {
	const hints = [
		accessory.quantity === null ? null : t('interspace', '{count} in stock', { count: accessory.quantity }),
		limits.min > 0 ? t('interspace', 'at least {count}', { count: limits.min }) : null,
		limits.max !== null && limits.max !== accessory.quantity ? t('interspace', 'at most {count}', { count: limits.max }) : null,
	]
	return hints.filter((hint) => hint !== null).join(', ')
}

// Administrators of a booked resource also see and change admin-only attributes.
const shownAttributes = computed(() => attributesFor(props.attributes ?? [], 'reservation', props.resources.some((resource) => resource.isAdmin && form.value.resourceIds.includes(resource.id))))

const reminderStartOptions = computed(() => reminderOptions(BEFORE_START, form.value.reminders.beforeStart))
const reminderEndOptions = computed(() => reminderOptions(BEFORE_END, form.value.reminders.beforeEnd))
const reminderStart = computed<ReminderOption | undefined>({
	get: () => reminderStartOptions.value.find((option) => option.id === form.value.reminders.beforeStart),
	set: (option) => {
		form.value.reminders.beforeStart = option?.id ?? null
	},
})
const reminderEnd = computed<ReminderOption | undefined>({
	get: () => reminderEndOptions.value.find((option) => option.id === form.value.reminders.beforeEnd),
	set: (option) => {
		form.value.reminders.beforeEnd = option?.id ?? null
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
	fieldErrorsByAttribute.value = {}
	violations.value = []
	failure.value = null
	waitFor.value = null
	let input: ReservationInput | null = null
	try {
		input = toInput(form.value, props.schedule.timezone, allAccessories.value, shownAttributes.value)
		const saved = props.reservation
			? await api.updateReservation(props.reservation.id, isSeries.value ? scope.value : 'this', input)
			: await api.createReservation(input)
		emit('saved', saved)
	} catch (error) {
		if (error instanceof ApiError && (error.body?.errors?.length ?? 0) > 0) {
			errors.value = fieldErrors(error.body)
			fieldErrorsByAttribute.value = attributeErrors(error.body)
		} else if (error instanceof ApiError && (error.body?.violations?.length ?? 0) > 0) {
			violations.value = error.body?.violations ?? []
			const resourceIds = conflictingResourceIds(violations.value)
			if (!props.reservation && input !== null && input.recurrence === null && resourceIds.length > 0) {
				waitFor.value = { resourceIds, start: input.start, end: input.end }
			}
		} else {
			failure.value = failureText(error, t('interspace', 'Could not save the reservation'))
		}
	} finally {
		saving.value = false
	}
}
/**
 * Wait for the booked time instead of booking it, and close the dialog.
 */
async function wait(): Promise<void> {
	if (!waitFor.value) {
		return
	}
	saving.value = true
	try {
		await joinWaitlist(waitFor.value.resourceIds, waitFor.value.start, waitFor.value.end)
		showSuccess(t('interspace', 'You will get a mail once this time is free'))
		emit('close')
	} catch (error) {
		failure.value = failureText(error, t('interspace', 'Could not join the waitlist'))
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
				<NcButton
					v-if="waitFor"
					variant="secondary"
					:disabled="saving"
					@click="wait">
					{{ t('interspace', 'Notify me when it becomes free') }}
				</NcButton>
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

			<RepeatFields v-model="form.repeat" :error="errors.recurrence" />

			<div class="reservation-dialog__row">
				<NcSelect
					v-model="reminderStart"
					:options="reminderStartOptions"
					:inputLabel="t('interspace', 'Reminder before the start')"
					:clearable="false" />
				<NcSelect
					v-model="reminderEnd"
					:options="reminderEndOptions"
					:inputLabel="t('interspace', 'Reminder before the end')"
					:clearable="false" />
			</div>

			<fieldset v-if="accessoryFields.length > 0" class="reservation-dialog__accessories">
				<legend>{{ t('interspace', 'Accessories') }}</legend>
				<NcTextField
					v-for="{ accessory, limits } in accessoryFields"
					:key="accessory.id"
					:modelValue="String(form.accessories[accessory.id] ?? 0)"
					type="number"
					min="0"
					:max="limits.max ?? undefined"
					:label="accessory.name"
					:helperText="accessoryHint(accessory, limits)"
					@update:modelValue="(value) => setQuantity(accessory.id, value)" />
				<p v-if="errors.accessories" class="reservation-dialog__error">
					{{ errors.accessories }}
				</p>
			</fieldset>

			<NcTextArea
				v-model="form.description"
				:label="t('interspace', 'Description')"
				resize="vertical" />

			<AttributeFields v-model="form.attributes" :attributes="shownAttributes" :errors="fieldErrorsByAttribute" />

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

.reservation-dialog__accessories {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(calc(var(--default-grid-baseline) * 45), 1fr));
	gap: calc(var(--default-grid-baseline) * 3);
	margin: 0;
	padding: 0;
	border: none;
}

.reservation-dialog__accessories legend {
	margin-block-end: var(--default-grid-baseline);
	font-weight: bold;
}

.reservation-dialog__accessories .reservation-dialog__error {
	grid-column: 1 / -1;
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
