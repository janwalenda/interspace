<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { BlackoutPeriod, GeneratedSlot, Occupancy, Resource, Schedule } from '../api/types.ts'

import { mdiChevronLeft, mdiChevronRight } from '@mdi/js'
import { showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import ScheduleDayGrid from './ScheduleDayGrid.vue'
import { api } from '../api/client.ts'
import { buildDayGrids } from '../schedule/grid.ts'
import { addDays, startOfWeek, today } from '../utils/dates.ts'

const props = defineProps<{
	schedule: Schedule
	resources: Resource[]
	/** Increase to reload the occupancy, e.g. after a booking was made. */
	refreshKey?: number
}>()

const emit = defineEmits<{
	select: [reservation: Occupancy]
	book: [resource: Resource, start: string, end: string]
}>()

const firstDay = ref(initialFirstDay())
const slots = ref<GeneratedSlot[]>([])
const occupancy = ref<Occupancy[]>([])
const blackouts = ref<BlackoutPeriod[]>([])
const loading = ref(false)

const days = computed(() => props.schedule.daysVisible)
const grids = computed(() => buildDayGrids(slots.value, props.resources, occupancy.value, Date.now(), blackouts.value))
const pickerDate = computed({
	get: () => new Date(`${firstDay.value}T12:00:00Z`),
	set: (date: Date) => {
		firstDay.value = days.value === 7 ? startOfWeek(date.toISOString().slice(0, 10), props.schedule.weekStart) : date.toISOString().slice(0, 10)
	},
})

/**
 * Today, or the start of the current week when a whole week is shown.
 *
 */
function initialFirstDay(): string {
	const current = today(props.schedule.timezone)
	return props.schedule.daysVisible === 7 ? startOfWeek(current, props.schedule.weekStart) : current
}

/**
 * Move by the number of visible days.
 *
 * @param direction -1 for the previous, 1 for the next period
 */
function move(direction: -1 | 1): void {
	firstDay.value = addDays(firstDay.value, direction * days.value)
}

/**
 * Jump back to the period containing today.
 *
 */
function goToToday(): void {
	firstDay.value = initialFirstDay()
}

/**
 * Load the slots of the visible days and their occupancy.
 *
 */
async function load(): Promise<void> {
	loading.value = true
	try {
		slots.value = await api.slots(props.schedule.id, firstDay.value, days.value)
		const first = slots.value[0]
		const last = slots.value.at(-1)
		const ids = props.resources.map((resource) => resource.id)
		const [occupied, blocked] = first && last && ids.length > 0
			? await Promise.all([api.occupancy(ids, first.start, last.end), api.blackoutPeriods(ids, first.start, last.end)])
			: [[], []]
		occupancy.value = occupied
		blackouts.value = blocked
	} catch (error) {
		showError(t('interspace', 'Could not load the schedule'))
		throw error
	} finally {
		loading.value = false
	}
}

watch(() => props.schedule.id, () => {
	firstDay.value = initialFirstDay()
})
watch([firstDay, () => props.schedule.id, () => props.resources, () => props.refreshKey], () => {
	void load().catch(() => undefined)
}, { immediate: true })

defineExpose({ reload: load })
</script>

<template>
	<div class="schedule-view">
		<header class="schedule-view__header">
			<h2 class="schedule-view__title">
				{{ schedule.name }}
			</h2>
			<div class="schedule-view__navigation">
				<NcButton variant="secondary" @click="goToToday">
					{{ t('interspace', 'Today') }}
				</NcButton>
				<NcButton variant="tertiary" :aria-label="t('interspace', 'Previous period')" @click="move(-1)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiChevronLeft" />
					</template>
				</NcButton>
				<NcButton variant="tertiary" :aria-label="t('interspace', 'Next period')" @click="move(1)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiChevronRight" />
					</template>
				</NcButton>
				<NcDateTimePickerNative
					id="interspace-first-day"
					v-model="pickerDate"
					class="schedule-view__date"
					type="date"
					:label="t('interspace', 'Go to date')"
					hideLabel />
			</div>
		</header>

		<NcEmptyContent
			v-if="resources.length === 0"
			:name="t('interspace', 'No resources')"
			:description="t('interspace', 'This schedule has no resources you can see.')" />
		<NcLoadingIcon v-else-if="loading && slots.length === 0" :size="44" class="schedule-view__loading" />
		<template v-else>
			<ScheduleDayGrid
				v-for="grid in grids"
				:key="grid.date"
				:grid="grid"
				:timeZone="schedule.timezone"
				@select="(reservation) => emit('select', reservation)"
				@book="(resource, start, end) => emit('book', resource, start, end)" />
		</template>
	</div>
</template>

<style scoped>
.schedule-view {
	padding: calc(var(--default-grid-baseline) * 4);
	padding-inline-start: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 4);
}

.schedule-view__header {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: calc(var(--default-grid-baseline) * 2);
	margin-block-end: calc(var(--default-grid-baseline) * 4);
}

.schedule-view__title {
	margin: 0;
}

.schedule-view__navigation {
	display: flex;
	flex-shrink: 0;
	align-items: center;
	gap: var(--default-grid-baseline);
}

.schedule-view__navigation > * {
	flex-shrink: 0;
}

.schedule-view__date {
	width: 160px;
}

.schedule-view__loading {
	margin-block-start: calc(var(--default-grid-baseline) * 10);
}
</style>
