<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Occupancy, Reservation, Resource } from '../api/types.ts'

import { mdiCalendarExport } from '@mdi/js'
import { showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { computed, ref, watch } from 'vue'
import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcChip from '@nextcloud/vue/components/NcChip'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcUserBubble from '@nextcloud/vue/components/NcUserBubble'
import { api, ApiError } from '../api/client.ts'
import { formatDateTimeRange } from '../utils/dates.ts'

const props = defineProps<{
	occupancy: Occupancy
	resources: Resource[]
	timeZone: string
}>()

const emit = defineEmits<{
	close: []
}>()

const details = ref<Reservation | null>(null)
const loading = ref(false)

const canSeeDetails = computed(() => props.occupancy.title !== null)
const title = computed(() => details.value?.title ?? props.occupancy.title ?? t('interspace', 'Reserved'))
const when = computed(() => formatDateTimeRange(props.occupancy.start, props.occupancy.end, props.timeZone))
const resourceNames = computed(() => props.resources
	.filter((resource) => props.occupancy.resourceIds.includes(resource.id))
	.map((resource) => resource.name)
	.join(', '))
const statusText = computed(() => props.occupancy.status === 'pending' ? t('interspace', 'Pending approval') : t('interspace', 'Confirmed'))
const icsUrl = computed(() => generateUrl('/apps/interspace/reservations/{id}.ics', { id: props.occupancy.id }))

watch(() => props.occupancy.id, async () => {
	details.value = null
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
				<h3>{{ t('interspace', 'Booked by') }}</h3>
				<NcUserBubble :user="details.owner" :displayName="details.owner" />
				<template v-if="details.participants.length + details.invitees.length > 0">
					<h3>{{ t('interspace', 'Participants') }}</h3>
					<ul class="reservation-sidebar__people">
						<li v-for="user in details.participants" :key="user">
							<NcUserBubble :user="user" :displayName="user" />
						</li>
						<li v-for="user in details.invitees" :key="user">
							<NcUserBubble :user="user" :displayName="user" />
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
				<NcButton variant="secondary" :href="icsUrl">
					<template #icon>
						<NcIconSvgWrapper :path="mdiCalendarExport" />
					</template>
					{{ t('interspace', 'Add to calendar (.ics)') }}
				</NcButton>
			</template>
		</div>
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

.reservation-sidebar__hint {
	margin-inline-start: var(--default-grid-baseline);
	color: var(--color-text-maxcontrast);
}
</style>
