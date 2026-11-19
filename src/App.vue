<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Occupancy, Resource } from './api/types.ts'

import { mdiCalendarClock } from '@mdi/js'
import { showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { computed, onMounted, ref } from 'vue'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import ReservationSidebar from './components/ReservationSidebar.vue'
import ScheduleView from './components/ScheduleView.vue'
import { useCatalogStore } from './stores/catalog.ts'

const catalog = useCatalogStore()
const selectedScheduleId = ref<number | null>(null)
const selectedReservation = ref<Occupancy | null>(null)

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
}

/**
 * Start booking a free slot (the dialog follows in #19).
 *
 * @param resource resource to book
 * @param start start of the selected slot (ISO 8601)
 * @param end end of the selected slot (ISO 8601)
 */
function book(resource: Resource, start: string, end: string): void {
	// The reservation dialog follows in #19.
	void [resource, start, end]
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
					:active="item.id === selectedScheduleId"
					@click="selectSchedule(item.id)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiCalendarClock" />
					</template>
				</NcAppNavigationItem>
			</template>
		</NcAppNavigation>

		<NcAppContent>
			<NcLoadingIcon v-if="catalog.loading" :size="44" class="interspace__loading" />
			<ScheduleView
				v-else-if="schedule"
				:schedule="schedule"
				:resources="scheduleResources"
				@select="(reservation) => selectedReservation = reservation"
				@book="book" />
			<NcEmptyContent
				v-else-if="catalog.loaded"
				:name="t('interspace', 'No schedules yet')"
				:description="catalog.isAppAdmin
					? t('interspace', 'Create a schedule and resources in the administration settings.')
					: t('interspace', 'An administrator has not set up any schedules yet.')">
				<template #icon>
					<NcIconSvgWrapper :path="mdiCalendarClock" />
				</template>
			</NcEmptyContent>
		</NcAppContent>

		<ReservationSidebar
			v-if="selectedReservation && schedule"
			:occupancy="selectedReservation"
			:resources="scheduleResources"
			:timeZone="schedule.timezone"
			@close="selectedReservation = null" />
	</NcContent>
</template>

<style scoped>
.interspace__loading {
	margin-block-start: calc(var(--default-grid-baseline) * 10);
}
</style>
