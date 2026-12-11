<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Accessory, Attribute, ChangeScope, Occupancy, Reservation, Resource } from '../api/types.ts'

import { mdiBellRingOutline, mdiCalendarExport, mdiCheck, mdiClose, mdiDelete, mdiLogin, mdiLogout, mdiPencil } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { computed, ref, watch } from 'vue'
import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcChip from '@nextcloud/vue/components/NcChip'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcUserBubble from '@nextcloud/vue/components/NcUserBubble'
import ScopePicker from './ScopePicker.vue'
import { api, ApiError } from '../api/client.ts'
import { failureText } from '../api/messages.ts'
import { attributeText } from '../attributes.ts'
import { accessorySummary } from '../reservation/accessories.ts'
import { checkInSummary } from '../reservation/checkIn.ts'
import { reminderSummary } from '../reservation/reminders.ts'
import { joinWaitlist, waitableResourceIds } from '../reservation/waitlist.ts'
import { formatDateTimeRange } from '../utils/dates.ts'

const props = defineProps<{
	occupancy: Occupancy
	resources: Resource[]
	timeZone: string
	/** all accessories, for their names */
	accessories?: Accessory[]
	/** all custom attributes, for their labels */
	attributes?: Attribute[]
}>()

const emit = defineEmits<{
	close: []
	edit: [reservation: Reservation]
	/** the reservation was deleted, approved, rejected or checked out */
	changed: []
}>()

const details = ref<Reservation | null>(null)
const loading = ref(false)
const busy = ref(false)
const confirmingDelete = ref(false)
const deleteScope = ref<ChangeScope>('this')
const rejecting = ref(false)
const rejectReason = ref('')
const waiting = ref(false)

const canSeeDetails = computed(() => props.occupancy.title !== null)
const title = computed(() => details.value?.title ?? props.occupancy.title ?? t('interspace', 'Reserved'))
const when = computed(() => formatDateTimeRange(props.occupancy.start, props.occupancy.end, props.timeZone))
const resourceNames = computed(() => props.resources
	.filter((resource) => props.occupancy.resourceIds.includes(resource.id))
	.map((resource) => resource.name)
	.join(', '))
const checkInText = computed(() => details.value?.checkIn ? checkInSummary(details.value.checkIn, props.timeZone) : '')
const reminderText = computed(() => details.value ? reminderSummary(details.value.reminders) : '')
const accessoryText = computed(() => accessorySummary(details.value?.accessories ?? [], props.accessories ?? []))
// The server only sends the values the user may see.
const attributeRows = computed(() => (props.attributes ?? [])
	.filter((attribute) => attribute.entity === 'reservation')
	.sort((a, b) => a.sortOrder - b.sortOrder || a.label.localeCompare(b.label))
	.map((attribute) => ({ id: attribute.id, label: attribute.label, text: attributeText(attribute, details.value?.attributes[attribute.id]) }))
	.filter((row) => row.text !== null))
const statusText = computed(() => props.occupancy.status === 'pending' ? t('interspace', 'Pending approval') : t('interspace', 'Confirmed'))
// Somebody else's reservation that has not started: the user can wait for it on resources they may book.
const waitableIds = computed(() => props.occupancy.isOwner || details.value?.canEdit === true || new Date(props.occupancy.start).getTime() <= Date.now()
	? []
	: waitableResourceIds(props.occupancy.resourceIds, props.resources))
const canDecide = computed(() => details.value?.status === 'pending'
	&& props.resources.some((resource) => resource.isAdmin && props.occupancy.resourceIds.includes(resource.id)))

/**
 * @param userId Nextcloud user ID
 */
function nameOf(userId: string): string {
	return details.value?.displayNames[userId] ?? userId
}

/**
 * Run a change of the reservation and tell the parent about it.
 *
 * @param change the API call
 * @param success message shown afterwards
 * @param failure message shown when the call fails
 */
async function act(change: () => Promise<unknown>, success: string, failure: string): Promise<void> {
	busy.value = true
	try {
		await change()
		showSuccess(success)
		emit('changed')
	} catch (error) {
		showError(failureText(error, failure))
	} finally {
		busy.value = false
		confirmingDelete.value = false
		rejecting.value = false
	}
}

/**
 * Delete the reservation within the chosen scope.
 */
function remove(): Promise<void> {
	const scope = (details.value?.occurrences ?? 1) > 1 ? deleteScope.value : 'this'
	return act(() => api.deleteReservation(props.occupancy.id, scope), t('interspace', 'Reservation cancelled'), t('interspace', 'Could not cancel the reservation'))
}

/**
 * Approve the pending reservation.
 */
function approve(): Promise<void> {
	return act(() => api.approveReservation(props.occupancy.id), t('interspace', 'Reservation approved'), t('interspace', 'Could not approve the reservation'))
}

/**
 * Reject the pending reservation with the entered reason.
 */
function reject(): Promise<void> {
	const reason = rejectReason.value.trim()
	return act(() => api.rejectReservation(props.occupancy.id, reason === '' ? null : reason), t('interspace', 'Reservation rejected'), t('interspace', 'Could not reject the reservation'))
}

/**
 * Check in to the occurrence; the sidebar stays open with the new status.
 */
async function checkIn(): Promise<void> {
	busy.value = true
	try {
		details.value = await api.checkIn(props.occupancy.id)
		showSuccess(t('interspace', 'Checked in'))
	} catch (error) {
		showError(failureText(error, t('interspace', 'Could not check in')))
	} finally {
		busy.value = false
	}
}

/**
 * Check out early, which frees the rest of the occurrence.
 */
function checkOut(): Promise<void> {
	return act(() => api.checkOut(props.occupancy.id), t('interspace', 'Checked out, the rest of the time is free again'), t('interspace', 'Could not check out'))
}

/**
 * Wait for the time of this reservation and get a mail once it is free.
 */
async function wait(): Promise<void> {
	busy.value = true
	try {
		await joinWaitlist(waitableIds.value, props.occupancy.start, props.occupancy.end)
		waiting.value = true
		showSuccess(t('interspace', 'You will get a mail once this time is free'))
	} catch (error) {
		showError(failureText(error, t('interspace', 'Could not join the waitlist')))
	} finally {
		busy.value = false
	}
}

const icsUrl = computed(() => generateUrl('/apps/interspace/reservations/{id}.ics', { id: props.occupancy.id }))

watch(() => props.occupancy.id, async () => {
	details.value = null
	waiting.value = false
	if (!canSeeDetails.value) {
		return
	}
	loading.value = true
	try {
		details.value = await api.reservation(props.occupancy.id)
	} catch (error) {
		if (!(error instanceof ApiError && error.status === 404)) {
			showError(t('interspace', 'Could not load the reservation'))
		}
	} finally {
		loading.value = false
	}
}, { immediate: true })
</script>

<template>
	<NcAppSidebar :name="title" :subname="when" @close="emit('close')">
		<div class="reservation-sidebar">
			<div class="reservation-sidebar__status">
				<NcChip :text="statusText" :variant="occupancy.status === 'pending' ? 'warning' : 'primary'" noClose />
				<NcChip
					v-if="occupancy.isRecurring"
					:text="t('interspace', 'Recurring')"
					variant="tertiary"
					noClose />
			</div>

			<NcNoteCard v-if="!canSeeDetails" type="info" :text="t('interspace', 'This time is booked by someone else.')" />
			<div v-if="waitableIds.length > 0" class="reservation-sidebar__waitlist">
				<p v-if="waiting">
					{{ t('interspace', 'You are on the waitlist for this time.') }}
				</p>
				<NcButton
					v-else
					variant="secondary"
					:disabled="busy"
					@click="wait">
					<template #icon>
						<NcIconSvgWrapper :path="mdiBellRingOutline" />
					</template>
					{{ t('interspace', 'Notify me when it becomes free') }}
				</NcButton>
			</div>

			<dl class="reservation-sidebar__facts">
				<dt>{{ t('interspace', 'Resources') }}</dt>
				<dd>{{ resourceNames }}</dd>
				<template v-if="occupancy.reference">
					<dt>{{ t('interspace', 'Reference') }}</dt>
					<dd><code>{{ occupancy.reference }}</code></dd>
				</template>
			</dl>

			<NcLoadingIcon v-if="loading" />
			<template v-else-if="details">
				<p v-if="details.description" class="reservation-sidebar__description">
					{{ details.description }}
				</p>
				<dl v-if="attributeRows.length > 0" class="reservation-sidebar__facts reservation-sidebar__attributes">
					<template v-for="row in attributeRows" :key="row.id">
						<dt>{{ row.label }}</dt>
						<dd>{{ row.text }}</dd>
					</template>
				</dl>
				<template v-if="details.checkIn">
					<h3>{{ t('interspace', 'Check-in') }}</h3>
					<p class="reservation-sidebar__check-in">
						{{ checkInText }}
					</p>
					<div v-if="details.checkIn.canCheckIn || details.checkIn.canCheckOut" class="reservation-sidebar__actions">
						<NcButton
							v-if="details.checkIn.canCheckIn"
							variant="primary"
							:disabled="busy"
							@click="checkIn">
							<template #icon>
								<NcIconSvgWrapper :path="mdiLogin" />
							</template>
							{{ t('interspace', 'Check in') }}
						</NcButton>
						<NcButton
							v-if="details.checkIn.canCheckOut"
							variant="secondary"
							:disabled="busy"
							@click="checkOut">
							<template #icon>
								<NcIconSvgWrapper :path="mdiLogout" />
							</template>
							{{ t('interspace', 'Check out') }}
						</NcButton>
					</div>
				</template>
				<template v-if="reminderText">
					<h3>{{ t('interspace', 'Reminders') }}</h3>
					<p>{{ reminderText }}</p>
				</template>
				<template v-if="accessoryText">
					<h3>{{ t('interspace', 'Accessories') }}</h3>
					<p>{{ accessoryText }}</p>
				</template>
				<h3>{{ t('interspace', 'Booked by') }}</h3>
				<NcUserBubble :user="details.owner" :displayName="nameOf(details.owner)" />
				<template v-if="details.participants.length + details.invitees.length > 0">
					<h3>{{ t('interspace', 'Participants') }}</h3>
					<ul class="reservation-sidebar__people">
						<li v-for="user in details.participants" :key="user">
							<NcUserBubble :user="user" :displayName="nameOf(user)" />
						</li>
						<li v-for="user in details.invitees" :key="user">
							<NcUserBubble :user="user" :displayName="nameOf(user)" />
							<span class="reservation-sidebar__hint">{{ t('interspace', 'invited') }}</span>
						</li>
					</ul>
				</template>
				<template v-if="details.guests.length > 0">
					<h3>{{ t('interspace', 'Guests') }}</h3>
					<ul class="reservation-sidebar__people">
						<li v-for="guest in details.guests" :key="guest.email">
							{{ guest.name ?? guest.email }}
							<span v-if="guest.name" class="reservation-sidebar__hint">{{ guest.email }}</span>
						</li>
					</ul>
				</template>
				<div v-if="canDecide" class="reservation-sidebar__actions">
					<NcButton variant="success" :disabled="busy" @click="approve">
						<template #icon>
							<NcIconSvgWrapper :path="mdiCheck" />
						</template>
						{{ t('interspace', 'Approve') }}
					</NcButton>
					<NcButton variant="error" :disabled="busy" @click="rejecting = true">
						<template #icon>
							<NcIconSvgWrapper :path="mdiClose" />
						</template>
						{{ t('interspace', 'Reject') }}
					</NcButton>
				</div>
				<div class="reservation-sidebar__actions">
					<NcButton
						v-if="details.canEdit"
						variant="primary"
						:disabled="busy"
						@click="emit('edit', details)">
						<template #icon>
							<NcIconSvgWrapper :path="mdiPencil" />
						</template>
						{{ t('interspace', 'Edit') }}
					</NcButton>
					<NcButton
						v-if="details.canEdit"
						variant="error"
						:disabled="busy"
						@click="confirmingDelete = true">
						<template #icon>
							<NcIconSvgWrapper :path="mdiDelete" />
						</template>
						{{ t('interspace', 'Cancel reservation') }}
					</NcButton>
					<NcButton variant="secondary" :href="icsUrl">
						<template #icon>
							<NcIconSvgWrapper :path="mdiCalendarExport" />
						</template>
						{{ t('interspace', 'Add to calendar (.ics)') }}
					</NcButton>
				</div>
			</template>
		</div>

		<NcDialog
			v-if="confirmingDelete && details"
			:name="t('interspace', 'Cancel reservation')"
			:message="t('interspace', 'Everybody involved is notified about the cancellation.')"
			isForm
			:open="true"
			@update:open="(open) => confirmingDelete = open"
			@submit="remove">
			<ScopePicker v-if="details.occurrences > 1" v-model="deleteScope" />
			<template #actions>
				<NcButton variant="tertiary" @click="confirmingDelete = false">
					{{ t('interspace', 'Keep reservation') }}
				</NcButton>
				<NcButton variant="error" type="submit" :disabled="busy">
					{{ t('interspace', 'Cancel reservation') }}
				</NcButton>
			</template>
		</NcDialog>

		<NcDialog
			v-if="rejecting"
			:name="t('interspace', 'Reject reservation')"
			isForm
			:open="true"
			@update:open="(open) => rejecting = open"
			@submit="reject">
			<NcTextArea v-model="rejectReason" :label="t('interspace', 'Reason (sent to the person who booked)')" />
			<template #actions>
				<NcButton variant="tertiary" @click="rejecting = false">
					{{ t('interspace', 'Back') }}
				</NcButton>
				<NcButton variant="error" type="submit" :disabled="busy">
					{{ t('interspace', 'Reject') }}
				</NcButton>
			</template>
		</NcDialog>
	</NcAppSidebar>
</template>

<style scoped>
.reservation-sidebar {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding: calc(var(--default-grid-baseline) * 4);
}

.reservation-sidebar__status {
	display: flex;
	gap: var(--default-grid-baseline);
}

.reservation-sidebar__facts {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 3);
	margin: 0;
}

.reservation-sidebar__attributes {
	margin-block-end: calc(var(--default-grid-baseline) * 3);
}

/* Multiline attributes keep their line breaks. */
.reservation-sidebar__attributes dd {
	white-space: pre-line;
}

.reservation-sidebar__facts dt,
.reservation-sidebar__facts dd {
	margin: 0;
	padding: 0;
	text-align: start;
}

.reservation-sidebar__facts dt {
	color: var(--color-text-maxcontrast);
}

.reservation-sidebar__description {
	white-space: pre-wrap;
}

.reservation-sidebar h3 {
	margin-block: calc(var(--default-grid-baseline) * 2) 0;
	font-size: 1em;
}

.reservation-sidebar__people {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
	margin: 0;
	padding: 0;
	list-style: none;
}

.reservation-sidebar__actions {
	display: flex;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline) * 2);
}

.reservation-sidebar__hint {
	margin-inline-start: var(--default-grid-baseline);
	color: var(--color-text-maxcontrast);
}
</style>
