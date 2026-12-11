<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Resource, Schedule, WaitlistEntry } from '../api/types.ts'

import { mdiClose } from '@mdi/js'
import { showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { api } from '../api/client.ts'
import { failureText } from '../api/messages.ts'
import { formatDateTimeRange } from '../utils/dates.ts'

const props = defineProps<{
	/** resources the user can see, for their names */
	resources: Resource[]
	/** schedules, for the time zones of the resources */
	schedules: Schedule[]
}>()

const emit = defineEmits<{
	close: []
}>()

const entries = ref<WaitlistEntry[]>([])
const loading = ref(true)
const busy = ref(false)

/**
 * Name of the resource an entry waits for.
 *
 * @param entry the waitlist entry
 */
function resourceName(entry: WaitlistEntry): string {
	return props.resources.find((resource) => resource.id === entry.resourceId)?.name ?? t('interspace', 'The resource')
}

/**
 * The time an entry waits for, in the time zone of the resource's schedule.
 *
 * @param entry the waitlist entry
 */
function when(entry: WaitlistEntry): string {
	const scheduleId = props.resources.find((resource) => resource.id === entry.resourceId)?.scheduleId
	const timeZone = props.schedules.find((schedule) => schedule.id === scheduleId)?.timezone ?? 'UTC'
	return formatDateTimeRange(entry.start, entry.end, timeZone)
}

/**
 * Stop waiting for a time.
 *
 * @param entry the waitlist entry
 */
async function leave(entry: WaitlistEntry): Promise<void> {
	busy.value = true
	try {
		await api.leaveWaitlist(entry.id)
		entries.value = entries.value.filter((candidate) => candidate.id !== entry.id)
	} catch (error) {
		showError(failureText(error, t('interspace', 'Could not leave the waitlist')))
	} finally {
		busy.value = false
	}
}

onMounted(async () => {
	try {
		entries.value = await api.waitlist()
	} catch (error) {
		showError(failureText(error, t('interspace', 'Could not load the waitlist')))
	} finally {
		loading.value = false
	}
})
</script>

<template>
	<NcDialog
		:name="t('interspace', 'Waitlist')"
		:open="true"
		@update:open="(open) => !open && emit('close')">
		<p class="waitlist__intro">
			{{ t('interspace', 'You get a mail as soon as one of these times is free again. Whoever books first gets it.') }}
		</p>
		<NcLoadingIcon v-if="loading" />
		<p v-else-if="entries.length === 0" class="waitlist__empty">
			{{ t('interspace', 'You are not waiting for any time.') }}
		</p>
		<ul v-else class="waitlist__entries">
			<li v-for="entry in entries" :key="entry.id" class="waitlist__entry">
				<span>
					<strong>{{ resourceName(entry) }}</strong>
					<br>
					{{ when(entry) }}
				</span>
				<NcButton
					variant="tertiary"
					:disabled="busy"
					:aria-label="t('interspace', 'Stop waiting')"
					:title="t('interspace', 'Stop waiting')"
					@click="leave(entry)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiClose" />
					</template>
				</NcButton>
			</li>
		</ul>
	</NcDialog>
</template>

<style scoped>
.waitlist__intro,
.waitlist__empty {
	color: var(--color-text-maxcontrast);
}

.waitlist__entries {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	margin: calc(var(--default-grid-baseline) * 3) 0;
	padding: 0;
	list-style: none;
}

.waitlist__entry {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: calc(var(--default-grid-baseline) * 2);
}
</style>
