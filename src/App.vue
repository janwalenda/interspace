<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Occupancy, Reservation, Resource } from './api/types.ts'

import { mdiBellRingOutline, mdiCalendarClock, mdiOfficeBuildingCogOutline } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { computed, onMounted, ref } from 'vue'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import ManagementView from './components/admin/ManagementView.vue'
import ReservationDialog from './components/ReservationDialog.vue'
import ReservationSidebar from './components/ReservationSidebar.vue'
import ScheduleView from './components/ScheduleView.vue'
import WaitlistDialog from './components/WaitlistDialog.vue'
import { useCatalogStore } from './stores/catalog.ts'

const catalog = useCatalogStore()
const selectedScheduleId = ref<number | null>(null)
const selectedReservation = ref<Occupancy | null>(null)
/** what the reservation dialog shows: a free slot to book or a reservation to change */
const dialog = ref<{ slot: { resourceId: number, start: string, end: string } } | { reservation: Reservation } | null>(null)
const refreshKey = ref(0)
const showWaitlist = ref(false)
/** whether the management view replaces the schedule */
const managing = ref(false)

const schedule = computed(() => catalog.schedules.find((candidate) => candidate.id === selectedScheduleId.value) ?? null)
const scheduleResources = computed(() => schedule.value ? catalog.resourcesOf(schedule.value.id) : [])

/**
 * Show a schedule and close the reservation details.
 *
 * @param id ID of the schedule to show
 */
function selectSchedule(id: number): void {
	selectedScheduleId.value = id
	selectedReservation.value = null
	managing.value = false
}

/**
 * Show the management view.
 */
function openManagement(): void {
	managing.value = true
	selectedReservation.value = null
}

/**
 * Load schedules and resources again after they were changed in the management view, so the
 * navigation lists new schedules right away.
 */
async function managementChanged(): Promise<void> {
	try {
		await catalog.load()
		if (!catalog.schedules.some((candidate) => candidate.id === selectedScheduleId.value)) {
			selectedScheduleId.value = catalog.schedules[0]?.id ?? null
		}
		refreshKey.value++
	} catch {
		showError(t('interspace', 'Could not load Interspace'))
	}
}

/**
 * Open the reservation dialog for a free slot.
 *
 * @param resource resource to book
 * @param start start of the selected slot (ISO 8601)
 * @param end end of the selected slot (ISO 8601)
 */
function book(resource: Resource, start: string, end: string): void {
	dialog.value = { slot: { resourceId: resource.id, start, end } }
}

/**
 * Open the reservation dialog for an existing reservation.
 *
 * @param reservation the reservation to change
 */
function edit(reservation: Reservation): void {
	dialog.value = { reservation }
}

/**
 * Show the saved reservation in the schedule.
 *
 * @param reservation the reservation as saved by the server
 */
function saved(reservation: Reservation): void {
	const created = dialog.value !== null && 'slot' in dialog.value
	dialog.value = null
	selectedReservation.value = null
	refreshKey.value++
	if (!created) {
		showSuccess(t('interspace', 'Reservation updated'))
	} else if (reservation.status === 'pending') {
		showSuccess(t('interspace', 'Reservation requested, it awaits approval'))
	} else {
		showSuccess(t('interspace', 'Reservation booked'))
	}
}

/**
 * Close the details of a reservation that was deleted or decided on, and refresh the schedule.
 */
function changed(): void {
	selectedReservation.value = null
	refreshKey.value++
}

onMounted(async () => {
	try {
		await catalog.load()
		selectedScheduleId.value = catalog.schedules[0]?.id ?? null
	} catch {
		showError(t('interspace', 'Could not load Interspace'))
	}
})
</script>

<template>
	<NcContent appName="interspace">
		<NcAppNavigation :aria-label="t('interspace', 'Schedules')">
			<template #list>
				<NcAppNavigationItem
					v-for="item in catalog.schedules"
					:key="item.id"
					:name="item.name"
					:active="!managing && item.id === selectedScheduleId"
					@click="selectSchedule(item.id)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiCalendarClock" />
					</template>
				</NcAppNavigationItem>
			</template>
			<template #footer>
				<ul class="interspace__footer">
					<NcAppNavigationItem
						v-if="catalog.canManage"
						:name="t('interspace', 'Management')"
						:active="managing"
						@click="openManagement">
						<template #icon>
							<NcIconSvgWrapper :path="mdiOfficeBuildingCogOutline" />
						</template>
					</NcAppNavigationItem>
					<NcAppNavigationItem :name="t('interspace', 'Waitlist')" @click="showWaitlist = true">
						<template #icon>
							<NcIconSvgWrapper :path="mdiBellRingOutline" />
						</template>
					</NcAppNavigationItem>
				</ul>
			</template>
		</NcAppNavigation>

		<NcAppContent>
			<ManagementView v-if="managing" @changed="managementChanged" />
			<NcLoadingIcon v-else-if="catalog.loading" :size="44" class="interspace__loading" />
			<ScheduleView
				v-else-if="schedule"
				:schedule="schedule"
				:resources="scheduleResources"
				:refreshKey="refreshKey"
				@select="(reservation) => selectedReservation = reservation"
				@book="book" />
			<NcEmptyContent
				v-else-if="catalog.loaded"
				:name="t('interspace', 'No schedules yet')"
				:description="catalog.isAppAdmin
					? t('interspace', 'Create a schedule and resources in the management or the administration settings.')
					: t('interspace', 'An administrator has not set up any schedules yet.')">
				<template #icon>
					<NcIconSvgWrapper :path="mdiCalendarClock" />
				</template>
			</NcEmptyContent>
		</NcAppContent>

		<ReservationSidebar
			v-if="!managing && selectedReservation && schedule"
			:occupancy="selectedReservation"
			:resources="scheduleResources"
			:timeZone="schedule.timezone"
			:accessories="catalog.accessories"
			:attributes="catalog.attributes"
			@close="selectedReservation = null"
			@edit="edit"
			@changed="changed" />

		<ReservationDialog
			v-if="dialog && schedule"
			:schedule="schedule"
			:resources="scheduleResources"
			:accessories="catalog.accessories"
			:attributes="catalog.attributes"
			v-bind="dialog"
			@saved="saved"
			@close="dialog = null" />

		<WaitlistDialog
			v-if="showWaitlist"
			:resources="catalog.resources"
			:schedules="catalog.schedules"
			@close="showWaitlist = false" />
	</NcContent>
</template>

<style scoped>
.interspace__footer {
	padding: var(--default-grid-baseline);
	list-style: none;
}

.interspace__loading {
	margin-block-start: calc(var(--default-grid-baseline) * 10);
}
</style>
