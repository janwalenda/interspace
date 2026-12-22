<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Area, Resource, ScheduleDetails } from '../../api/types.ts'

import { mdiCalendarClock, mdiDelete, mdiFolderPlusOutline, mdiOfficeBuildingCogOutline, mdiPencil, mdiPlus } from '@mdi/js'
import { showConfirmation, showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { computed, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import AreaEditor from './AreaEditor.vue'
import ResourceEditor from './ResourceEditor.vue'
import ScheduleEditor from './ScheduleEditor.vue'
import { areaRows } from '../../admin/areas.ts'
import { failureText } from '../../api/messages.ts'
import { useAdminStore } from '../../stores/admin.ts'

const emit = defineEmits<{
	/** something was saved or deleted */
	changed: []
}>()

const admin = useAdminStore()
const areaEditor = ref<{ area?: Area, parentId?: number | null } | null>(null)
const scheduleEditor = ref<{ schedule?: ScheduleDetails, areaId?: number | null } | null>(null)
const resourceEditor = ref<{ resource?: Resource, scheduleId?: number } | null>(null)

const rows = computed(() => areaRows(admin.areas))
const knownAreas = computed(() => new Set(admin.areas.map((area) => area.id)))
/** administered schedules that are not shown below one of the user's areas */
const otherSchedules = computed(() => admin.sortedSchedules.filter((schedule) => schedule.areaId === null || !knownAreas.value.has(schedule.areaId)))
/** resources the user administers directly, in schedules they do not administer */
const otherResources = computed(() => {
	const shown = new Set(admin.schedules.map((schedule) => schedule.id))
	return admin.resources.filter((resource) => !shown.has(resource.scheduleId))
})
const isEmpty = computed(() => admin.areas.length === 0 && admin.schedules.length === 0 && admin.resources.length === 0)

/**
 * @param areaId ID of the area
 */
function schedulesIn(areaId: number): ScheduleDetails[] {
	return admin.sortedSchedules.filter((schedule) => schedule.areaId === areaId)
}

onMounted(async () => {
	try {
		await admin.loadManagement()
	} catch {
		showError(t('interspace', 'Could not load the management'))
	}
})

/**
 * Close an editor and tell the app that data may have changed.
 */
function closed(): void {
	areaEditor.value = null
	scheduleEditor.value = null
	resourceEditor.value = null
	emit('changed')
}

/**
 * Ask before deleting something.
 *
 * @param name name of the thing to delete
 * @param text consequences of deleting it
 * @param remove the deletion
 */
async function confirmDelete(name: string, text: string, remove: () => Promise<void>): Promise<void> {
	const confirmed = await showConfirmation({
		name: t('interspace', 'Delete {name}?', { name }),
		text,
		labelConfirm: t('interspace', 'Delete'),
		labelReject: t('interspace', 'Keep'),
		severity: 'warning',
	}).catch(() => false)
	if (!confirmed) {
		return
	}
	try {
		await remove()
		showSuccess(t('interspace', 'Deleted'))
		emit('changed')
	} catch (error) {
		showError(failureText(error, t('interspace', 'Could not delete {name}', { name })))
	}
}
</script>

<template>
	<div class="management">
		<div class="management__header">
			<h2>{{ t('interspace', 'Management') }}</h2>
			<NcButton v-if="admin.isAppAdmin" variant="secondary" @click="areaEditor = { parentId: null }">
				<template #icon>
					<NcIconSvgWrapper :path="mdiFolderPlusOutline" />
				</template>
				{{ t('interspace', 'Add area') }}
			</NcButton>
		</div>

		<NcLoadingIcon v-if="admin.loading" :size="44" />
		<NcEmptyContent
			v-else-if="admin.loaded && isEmpty"
			:name="t('interspace', 'Nothing to manage yet')"
			:description="admin.isAppAdmin
				? t('interspace', 'Add an area to let others manage their own rooms.')
				: t('interspace', 'You do not administer any areas, schedules or resources.')">
			<template #icon>
				<NcIconSvgWrapper :path="mdiOfficeBuildingCogOutline" />
			</template>
		</NcEmptyContent>
		<template v-else-if="admin.loaded">
			<ul class="management__tree" :aria-label="t('interspace', 'Areas')">
				<li
					v-for="row in rows"
					:key="row.area.id"
					class="management__area"
					:style="{ marginInlineStart: `calc(var(--default-grid-baseline) * ${row.depth * 6})` }">
					<div class="management__item">
						<NcIconSvgWrapper :path="mdiOfficeBuildingCogOutline" />
						<span class="management__name">
							{{ row.area.name }}
							<span v-if="row.area.description" class="management__detail">{{ row.area.description }}</span>
						</span>
						<template v-if="row.area.canEdit">
							<NcButton variant="tertiary" :aria-label="t('interspace', 'Add sub-area to {name}', { name: row.area.name })" @click="areaEditor = { parentId: row.area.id }">
								<template #icon>
									<NcIconSvgWrapper :path="mdiFolderPlusOutline" />
								</template>
							</NcButton>
							<NcButton variant="tertiary" :aria-label="t('interspace', 'Add schedule to {name}', { name: row.area.name })" @click="scheduleEditor = { areaId: row.area.id }">
								<template #icon>
									<NcIconSvgWrapper :path="mdiPlus" />
								</template>
							</NcButton>
							<NcButton variant="tertiary" :aria-label="t('interspace', 'Edit {name}', { name: row.area.name })" @click="areaEditor = { area: row.area }">
								<template #icon>
									<NcIconSvgWrapper :path="mdiPencil" />
								</template>
							</NcButton>
						</template>
						<NcButton
							v-if="row.area.canDelete"
							variant="tertiary"
							:aria-label="t('interspace', 'Delete {name}', { name: row.area.name })"
							@click="confirmDelete(row.area.name, t('interspace', 'Only areas without sub-areas and schedules can be deleted.'), () => admin.deleteArea(row.area.id))">
							<template #icon>
								<NcIconSvgWrapper :path="mdiDelete" />
							</template>
						</NcButton>
					</div>
					<ul class="management__schedules">
						<li v-for="schedule in schedulesIn(row.area.id)" :key="schedule.id">
							<div class="management__item">
								<NcIconSvgWrapper :path="mdiCalendarClock" />
								<span class="management__name">{{ schedule.name }}</span>
								<NcButton variant="tertiary" :aria-label="t('interspace', 'Add resource to {schedule}', { schedule: schedule.name })" @click="resourceEditor = { scheduleId: schedule.id }">
									<template #icon>
										<NcIconSvgWrapper :path="mdiPlus" />
									</template>
								</NcButton>
								<NcButton variant="tertiary" :aria-label="t('interspace', 'Edit {name}', { name: schedule.name })" @click="scheduleEditor = { schedule }">
									<template #icon>
										<NcIconSvgWrapper :path="mdiPencil" />
									</template>
								</NcButton>
								<NcButton
									v-if="admin.maySetUpIn(schedule.areaId)"
									variant="tertiary"
									:aria-label="t('interspace', 'Delete {name}', { name: schedule.name })"
									@click="confirmDelete(schedule.name, t('interspace', 'Only schedules without resources can be deleted.'), () => admin.deleteSchedule(schedule.id))">
									<template #icon>
										<NcIconSvgWrapper :path="mdiDelete" />
									</template>
								</NcButton>
							</div>
							<ul class="management__resources">
								<li v-for="resource in admin.resourcesOf(schedule.id)" :key="resource.id" class="management__item">
									<span class="management__swatch" :style="{ backgroundColor: resource.color ?? 'var(--color-primary-element)' }" />
									<span class="management__name">{{ resource.name }}</span>
									<NcButton variant="tertiary" :aria-label="t('interspace', 'Edit {name}', { name: resource.name })" @click="resourceEditor = { resource }">
										<template #icon>
											<NcIconSvgWrapper :path="mdiPencil" />
										</template>
									</NcButton>
									<NcButton
										variant="tertiary"
										:aria-label="t('interspace', 'Delete {name}', { name: resource.name })"
										@click="confirmDelete(resource.name, t('interspace', 'All reservations of this resource are deleted as well.'), () => admin.deleteResource(resource.id))">
										<template #icon>
											<NcIconSvgWrapper :path="mdiDelete" />
										</template>
									</NcButton>
								</li>
							</ul>
						</li>
					</ul>
				</li>
			</ul>

			<section v-if="otherSchedules.length > 0 || admin.isAppAdmin" class="management__section">
				<h3>{{ t('interspace', 'Schedules without an area') }}</h3>
				<ul class="management__schedules">
					<li v-for="schedule in otherSchedules" :key="schedule.id">
						<div class="management__item">
							<NcIconSvgWrapper :path="mdiCalendarClock" />
							<span class="management__name">{{ schedule.name }}</span>
							<NcButton variant="tertiary" :aria-label="t('interspace', 'Add resource to {schedule}', { schedule: schedule.name })" @click="resourceEditor = { scheduleId: schedule.id }">
								<template #icon>
									<NcIconSvgWrapper :path="mdiPlus" />
								</template>
							</NcButton>
							<NcButton variant="tertiary" :aria-label="t('interspace', 'Edit {name}', { name: schedule.name })" @click="scheduleEditor = { schedule }">
								<template #icon>
									<NcIconSvgWrapper :path="mdiPencil" />
								</template>
							</NcButton>
						</div>
						<ul class="management__resources">
							<li v-for="resource in admin.resourcesOf(schedule.id)" :key="resource.id" class="management__item">
								<span class="management__swatch" :style="{ backgroundColor: resource.color ?? 'var(--color-primary-element)' }" />
								<span class="management__name">{{ resource.name }}</span>
								<NcButton variant="tertiary" :aria-label="t('interspace', 'Edit {name}', { name: resource.name })" @click="resourceEditor = { resource }">
									<template #icon>
										<NcIconSvgWrapper :path="mdiPencil" />
									</template>
								</NcButton>
							</li>
						</ul>
					</li>
				</ul>
				<NcButton v-if="admin.isAppAdmin" variant="secondary" @click="scheduleEditor = { areaId: null }">
					<template #icon>
						<NcIconSvgWrapper :path="mdiPlus" />
					</template>
					{{ t('interspace', 'Add schedule') }}
				</NcButton>
			</section>

			<section v-if="otherResources.length > 0" class="management__section">
				<h3>{{ t('interspace', 'Resources') }}</h3>
				<ul class="management__resources">
					<li v-for="resource in otherResources" :key="resource.id" class="management__item">
						<span class="management__swatch" :style="{ backgroundColor: resource.color ?? 'var(--color-primary-element)' }" />
						<span class="management__name">{{ resource.name }}</span>
						<NcButton variant="tertiary" :aria-label="t('interspace', 'Edit {name}', { name: resource.name })" @click="resourceEditor = { resource }">
							<template #icon>
								<NcIconSvgWrapper :path="mdiPencil" />
							</template>
						</NcButton>
					</li>
				</ul>
			</section>
		</template>

		<AreaEditor v-if="areaEditor" v-bind="areaEditor" @close="closed" />
		<ScheduleEditor v-if="scheduleEditor" v-bind="scheduleEditor" @close="closed" />
		<ResourceEditor v-if="resourceEditor" v-bind="resourceEditor" @close="closed" />
	</div>
</template>

<style scoped>
.management {
	padding: calc(var(--default-grid-baseline) * 4);
	padding-inline-start: calc(var(--default-grid-baseline) * 14);
	max-width: calc(var(--default-grid-baseline) * 200);
}

.management__header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: calc(var(--default-grid-baseline) * 2);
	margin-block-end: calc(var(--default-grid-baseline) * 4);
}

.management__header h2 {
	margin: 0;
}

.management ul {
	margin: 0;
	padding: 0;
	list-style: none;
}

.management__area {
	margin-block-end: calc(var(--default-grid-baseline) * 2);
}

.management .management__schedules,
.management .management__resources {
	margin-inline-start: calc(var(--default-grid-baseline) * 6);
}

.management__item {
	display: flex;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
	border-block-end: 1px solid var(--color-border);
}

.management__name {
	flex: 1;
	padding-block: var(--default-grid-baseline);
}

.management__detail {
	margin-inline-start: calc(var(--default-grid-baseline) * 2);
	color: var(--color-text-maxcontrast);
}

.management__swatch {
	flex: 0 0 auto;
	width: calc(var(--default-grid-baseline) * 3);
	height: calc(var(--default-grid-baseline) * 3);
	border-radius: 50%;
}

.management__section {
	margin-block-start: calc(var(--default-grid-baseline) * 6);
}

.management__section h3 {
	margin-block: 0 var(--default-grid-baseline);
	font-size: 1em;
	font-weight: bold;
}
</style>
