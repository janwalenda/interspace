<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Accessory, Attribute, AttributeEntity, Blackout, BlackoutResult, Quota, Resource, ScheduleDetails } from '../../api/types.ts'

import { mdiCalendarClock, mdiDelete, mdiPencil, mdiPlus } from '@mdi/js'
import { showConfirmation, showError, showSuccess } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import { onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import AccessoryEditor from './AccessoryEditor.vue'
import AttributeEditor from './AttributeEditor.vue'
import BlackoutEditor from './BlackoutEditor.vue'
import CatalogList from './CatalogList.vue'
import GroupPicker from './GroupPicker.vue'
import QuotaEditor from './QuotaEditor.vue'
import ResourceEditor from './ResourceEditor.vue'
import ScheduleEditor from './ScheduleEditor.vue'
import { minutesToTime } from '../../admin/forms.ts'
import { ApiError } from '../../api/client.ts'
import { failureText } from '../../api/messages.ts'
import { entityName, typeName } from '../../attributes.ts'
import { useAdminStore } from '../../stores/admin.ts'
import { formatDateTimeRange } from '../../utils/dates.ts'

const admin = useAdminStore()
const forbidden = ref(false)
const scheduleEditor = ref<{ schedule?: ScheduleDetails } | null>(null)
const resourceEditor = ref<{ resource?: Resource, scheduleId?: number } | null>(null)
const blackoutEditor = ref<{ blackout?: Blackout } | null>(null)
const accessoryEditor = ref<{ accessory?: Accessory } | null>(null)
const quotaEditor = ref<{ quota?: Quota } | null>(null)
const attributeEditor = ref<{ attribute?: Attribute, entity?: AttributeEntity } | null>(null)
const ATTRIBUTE_ENTITIES: AttributeEntity[] = ['reservation', 'resource', 'resource_type']

/**
 * Custom attributes of one kind of entity in display order.
 *
 * @param entity the kind of entity
 */
function attributesOf(entity: AttributeEntity): Attribute[] {
	return admin.attributes
		.filter((attribute) => attribute.entity === entity)
		.sort((a, b) => a.sortOrder - b.sortOrder || a.label.localeCompare(b.label))
}

/**
 * Kind and flags of a custom attribute.
 *
 * @param attribute the attribute
 */
function attributeDetails(attribute: Attribute): string {
	return [
		typeName(attribute.type),
		attribute.required ? t('interspace', 'required') : null,
		attribute.adminOnly ? t('interspace', 'only administrators') : null,
	].filter((part) => part !== null).join(', ')
}

/**
 * Stock and resources of an accessory.
 *
 * @param accessory the accessory
 */
function accessoryDetails(accessory: Accessory): string {
	const stock = accessory.quantity === null
		? t('interspace', 'unlimited')
		: n('interspace', '%n in stock', '%n in stock', accessory.quantity)
	if (accessory.resources.length === 0) {
		return t('interspace', '{stock}, with every resource', { stock })
	}
	const names = accessory.resources.map((binding) => admin.resources.find((resource) => resource.id === binding.resourceId)?.name ?? String(binding.resourceId)).join(', ')
	return t('interspace', '{stock}, only with {resources}', { stock, resources: names })
}

/**
 * Where and when a blackout applies.
 *
 * @param blackout the blackout
 */
function blackoutDetails(blackout: Blackout): string {
	const timeZone = admin.schedules.find((schedule) => schedule.id === blackout.scheduleId)?.timezone ?? 'UTC'
	const names = blackout.resourceIds.map((id) => admin.resources.find((resource) => resource.id === id)?.name ?? String(id)).join(', ')
	const when = formatDateTimeRange(blackout.start, blackout.end, timeZone)
	return blackout.occurrences > 1
		? n('interspace', '{resources}, {when} and %n more time', '{resources}, {when} and %n more times', blackout.occurrences - 1, { resources: names, when })
		: t('interspace', '{resources}, {when}', { resources: names, when })
}

/**
 * Show the saved blackout and what happened to the reservations it covers.
 *
 * @param result the server's answer
 */
function blackoutSaved(result: BlackoutResult): void {
	admin.blackoutSaved(result.blackout)
	blackoutEditor.value = null
	showSuccess(result.cancelled.length > 0
		? n('interspace', 'Blackout saved, %n reservation cancelled', 'Blackout saved, %n reservations cancelled', result.cancelled.length)
		: t('interspace', 'Blackout saved'))
}

onMounted(async () => {
	try {
		await admin.load()
	} catch (error) {
		if (error instanceof ApiError && error.status === 403) {
			forbidden.value = true
		} else {
			showError(t('interspace', 'Could not load the Interspace settings'))
		}
	}
})

/**
 * Store a change right away and confirm it.
 *
 * @param change the change to send
 * @param failure message shown when the change fails
 */
async function apply(change: () => Promise<unknown>, failure: string = t('interspace', 'Could not save')): Promise<void> {
	try {
		await change()
		showSuccess(t('interspace', 'Saved'))
	} catch (error) {
		showError(failureText(error, failure))
	}
}

/**
 * Daily opening hours of a schedule, e.g. 08:00–18:00.
 *
 * @param schedule the schedule
 */
function hours(schedule: ScheduleDetails): string {
	if (schedule.slots.length === 0) {
		return ''
	}
	const start = Math.min(...schedule.slots.map((slot) => slot.startMinute))
	const end = Math.max(...schedule.slots.map((slot) => slot.endMinute))
	return `${minutesToTime(start)}–${minutesToTime(end)}`
}

/**
 * Ask before deleting, since reservations are deleted with it.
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
	if (confirmed) {
		await apply(remove, t('interspace', 'Could not delete {name}', { name }))
	}
}

/**
 * A quota in words, e.g. "8 hours per week".
 *
 * @param quota the quota
 */
function quotaLimit(quota: Quota): string {
	const hours = quota.unit === 'hours'
	switch (quota.period) {
		case 'day': return hours
			? n('interspace', '%n hour per day', '%n hours per day', quota.amount)
			: n('interspace', '%n reservation per day', '%n reservations per day', quota.amount)
		case 'week': return hours
			? n('interspace', '%n hour per week', '%n hours per week', quota.amount)
			: n('interspace', '%n reservation per week', '%n reservations per week', quota.amount)
		case 'month': return hours
			? n('interspace', '%n hour per month', '%n hours per month', quota.amount)
			: n('interspace', '%n reservation per month', '%n reservations per month', quota.amount)
		case 'year': return hours
			? n('interspace', '%n hour per year', '%n hours per year', quota.amount)
			: n('interspace', '%n reservation per year', '%n reservations per year', quota.amount)
	}
	return String(quota.amount)
}

/**
 * Who and what a quota applies to.
 *
 * @param quota the quota
 */
function quotaScope(quota: Quota): string {
	const where = quota.resourceId !== null
		? admin.resources.find((resource) => resource.id === quota.resourceId)?.name ?? String(quota.resourceId)
		: quota.scheduleId !== null
			? admin.schedules.find((schedule) => schedule.id === quota.scheduleId)?.name ?? String(quota.scheduleId)
			: t('interspace', 'all resources')
	return quota.groupId === null
		? t('interspace', 'everybody, {where}', { where })
		: t('interspace', 'group {group}, {where}', { group: quota.groupId, where })
}
</script>

<template>
	<div class="interspace-admin">
		<NcLoadingIcon v-if="admin.loading" :size="44" />
		<NcEmptyContent
			v-else-if="forbidden"
			:name="t('interspace', 'No access')"
			:description="t('interspace', 'Only Interspace administrators can change these settings.')">
			<template #icon>
				<NcIconSvgWrapper :path="mdiCalendarClock" />
			</template>
		</NcEmptyContent>
		<template v-else-if="admin.loaded">
			<NcSettingsSection
				:name="t('interspace', 'Interspace')"
				:description="t('interspace', 'General rules for all schedules and resources.')">
				<div class="interspace-admin__stack">
					<NcCheckboxRadioSwitch
						:modelValue="admin.settings.pendingBlocksSlots"
						type="switch"
						@update:modelValue="(value: boolean) => apply(() => admin.saveSettings({ pendingBlocksSlots: value }))">
						{{ t('interspace', 'Reservations waiting for approval block their time') }}
					</NcCheckboxRadioSwitch>
					<GroupPicker
						:modelValue="admin.appAdminGroups"
						:label="t('interspace', 'Groups that administer Interspace')"
						@update:modelValue="(groups) => apply(() => admin.saveAdminGroups('app', null, groups))" />
					<p class="interspace-admin__detail interspace-admin__hint">
						{{ t('interspace', 'Nextcloud administrators can always administer Interspace.') }}
					</p>
				</div>
			</NcSettingsSection>

			<NcSettingsSection
				:name="t('interspace', 'Schedules')"
				:description="t('interspace', 'A schedule defines the time zone and the time slots in which its resources can be booked.')">
				<ul class="interspace-admin__list">
					<li v-for="schedule in admin.sortedSchedules" :key="schedule.id" class="interspace-admin__item">
						<span class="interspace-admin__name">
							{{ schedule.name }}
							<span class="interspace-admin__detail">
								{{ n('interspace', '{timezone}, {hours}, %n resource', '{timezone}, {hours}, %n resources', admin.resourcesOf(schedule.id).length, { timezone: schedule.timezone, hours: hours(schedule) }) }}
							</span>
						</span>
						<NcButton variant="tertiary" :aria-label="t('interspace', 'Edit {name}', { name: schedule.name })" @click="scheduleEditor = { schedule }">
							<template #icon>
								<NcIconSvgWrapper :path="mdiPencil" />
							</template>
						</NcButton>
						<NcButton
							variant="tertiary"
							:aria-label="t('interspace', 'Delete {name}', { name: schedule.name })"
							@click="confirmDelete(schedule.name, t('interspace', 'Only schedules without resources can be deleted.'), () => admin.deleteSchedule(schedule.id))">
							<template #icon>
								<NcIconSvgWrapper :path="mdiDelete" />
							</template>
						</NcButton>
					</li>
				</ul>
				<NcButton variant="secondary" @click="scheduleEditor = {}">
					<template #icon>
						<NcIconSvgWrapper :path="mdiPlus" />
					</template>
					{{ t('interspace', 'Add schedule') }}
				</NcButton>
			</NcSettingsSection>

			<NcSettingsSection
				:name="t('interspace', 'Resources')"
				:description="t('interspace', 'Rooms, equipment and anything else that can be booked.')">
				<p v-if="admin.schedules.length === 0" class="interspace-admin__detail">
					{{ t('interspace', 'Add a schedule first.') }}
				</p>
				<div v-for="schedule in admin.sortedSchedules" :key="schedule.id" class="interspace-admin__schedule">
					<h3>{{ schedule.name }}</h3>
					<ul class="interspace-admin__list">
						<li v-for="resource in admin.resourcesOf(schedule.id)" :key="resource.id" class="interspace-admin__item">
							<span class="interspace-admin__swatch" :style="{ backgroundColor: resource.color ?? 'var(--color-primary-element)' }" />
							<span class="interspace-admin__name">
								{{ resource.name }}
								<span class="interspace-admin__detail">
									<template v-if="resource.status === 'unavailable'">{{ t('interspace', 'unavailable') }}</template>
									<template v-else-if="resource.status === 'hidden'">{{ t('interspace', 'hidden') }}</template>
									<template v-if="resource.requiresApproval"> {{ t('interspace', 'needs approval') }}</template>
								</span>
							</span>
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
					<NcButton variant="secondary" @click="resourceEditor = { scheduleId: schedule.id }">
						<template #icon>
							<NcIconSvgWrapper :path="mdiPlus" />
						</template>
						{{ t('interspace', 'Add resource to {schedule}', { schedule: schedule.name }) }}
					</NcButton>
				</div>
			</NcSettingsSection>

			<NcSettingsSection
				:name="t('interspace', 'Blackouts')"
				:description="t('interspace', 'Times in which resources cannot be booked, e.g. for maintenance or holidays.')">
				<p v-if="admin.blackouts.length === 0" class="interspace-admin__detail interspace-admin__empty">
					{{ t('interspace', 'No blackouts yet.') }}
				</p>
				<ul v-else class="interspace-admin__list">
					<li v-for="blackout in admin.blackouts" :key="blackout.id" class="interspace-admin__item">
						<span class="interspace-admin__name">
							{{ blackout.title }}
							<span class="interspace-admin__detail">{{ blackoutDetails(blackout) }}</span>
						</span>
						<NcButton variant="tertiary" :aria-label="t('interspace', 'Edit {name}', { name: blackout.title })" @click="blackoutEditor = { blackout }">
							<template #icon>
								<NcIconSvgWrapper :path="mdiPencil" />
							</template>
						</NcButton>
						<NcButton
							variant="tertiary"
							:aria-label="t('interspace', 'Delete {name}', { name: blackout.title })"
							@click="confirmDelete(blackout.title, t('interspace', 'The resources can be booked again at these times.'), () => admin.deleteBlackout(blackout.id))">
							<template #icon>
								<NcIconSvgWrapper :path="mdiDelete" />
							</template>
						</NcButton>
					</li>
				</ul>
				<NcButton variant="secondary" :disabled="admin.schedules.length === 0" @click="blackoutEditor = {}">
					<template #icon>
						<NcIconSvgWrapper :path="mdiPlus" />
					</template>
					{{ t('interspace', 'Add blackout') }}
				</NcButton>
			</NcSettingsSection>

			<NcSettingsSection
				:name="t('interspace', 'Quotas')"
				:description="t('interspace', 'Limit how many hours or reservations people may book per day, week, month or year.')">
				<p v-if="admin.quotas.length === 0" class="interspace-admin__detail interspace-admin__empty">
					{{ t('interspace', 'No quotas yet.') }}
				</p>
				<ul v-else class="interspace-admin__list">
					<li v-for="quota in admin.quotas" :key="quota.id" class="interspace-admin__item">
						<span class="interspace-admin__name">
							{{ quotaLimit(quota) }}
							<span class="interspace-admin__detail">{{ quotaScope(quota) }}</span>
						</span>
						<NcButton variant="tertiary" :aria-label="t('interspace', 'Edit {name}', { name: quotaLimit(quota) })" @click="quotaEditor = { quota }">
							<template #icon>
								<NcIconSvgWrapper :path="mdiPencil" />
							</template>
						</NcButton>
						<NcButton
							variant="tertiary"
							:aria-label="t('interspace', 'Delete {name}', { name: quotaLimit(quota) })"
							@click="confirmDelete(quotaLimit(quota), t('interspace', 'Existing reservations are kept.'), () => admin.deleteQuota(quota.id))">
							<template #icon>
								<NcIconSvgWrapper :path="mdiDelete" />
							</template>
						</NcButton>
					</li>
				</ul>
				<NcButton variant="secondary" @click="quotaEditor = {}">
					<template #icon>
						<NcIconSvgWrapper :path="mdiPlus" />
					</template>
					{{ t('interspace', 'Add quota') }}
				</NcButton>
			</NcSettingsSection>

			<NcSettingsSection
				:name="t('interspace', 'Accessories')"
				:description="t('interspace', 'Countable add-ons such as projectors that users book together with resources.')">
				<p v-if="admin.accessories.length === 0" class="interspace-admin__detail interspace-admin__empty">
					{{ t('interspace', 'No accessories yet.') }}
				</p>
				<ul v-else class="interspace-admin__list">
					<li v-for="accessory in admin.accessories" :key="accessory.id" class="interspace-admin__item">
						<span class="interspace-admin__name">
							{{ accessory.name }}
							<span class="interspace-admin__detail">{{ accessoryDetails(accessory) }}</span>
						</span>
						<NcButton variant="tertiary" :aria-label="t('interspace', 'Edit {name}', { name: accessory.name })" @click="accessoryEditor = { accessory }">
							<template #icon>
								<NcIconSvgWrapper :path="mdiPencil" />
							</template>
						</NcButton>
						<NcButton
							variant="tertiary"
							:aria-label="t('interspace', 'Delete {name}', { name: accessory.name })"
							@click="confirmDelete(accessory.name, t('interspace', 'Reservations that booked it keep their resources.'), () => admin.deleteAccessory(accessory.id))">
							<template #icon>
								<NcIconSvgWrapper :path="mdiDelete" />
							</template>
						</NcButton>
					</li>
				</ul>
				<NcButton variant="secondary" @click="accessoryEditor = {}">
					<template #icon>
						<NcIconSvgWrapper :path="mdiPlus" />
					</template>
					{{ t('interspace', 'Add accessory') }}
				</NcButton>
			</NcSettingsSection>

			<NcSettingsSection
				:name="t('interspace', 'Custom fields')"
				:description="t('interspace', 'Additional information for reservations, resources and resource types, e.g. a cost center.')">
				<div v-for="entity in ATTRIBUTE_ENTITIES" :key="entity" class="interspace-admin__schedule">
					<h3>{{ entityName(entity) }}</h3>
					<p v-if="attributesOf(entity).length === 0" class="interspace-admin__detail interspace-admin__empty">
						{{ t('interspace', 'No fields yet.') }}
					</p>
					<ul v-else class="interspace-admin__list">
						<li v-for="attribute in attributesOf(entity)" :key="attribute.id" class="interspace-admin__item">
							<span class="interspace-admin__name">
								{{ attribute.label }}
								<span class="interspace-admin__detail">{{ attributeDetails(attribute) }}</span>
							</span>
							<NcButton variant="tertiary" :aria-label="t('interspace', 'Edit {name}', { name: attribute.label })" @click="attributeEditor = { attribute }">
								<template #icon>
									<NcIconSvgWrapper :path="mdiPencil" />
								</template>
							</NcButton>
							<NcButton
								variant="tertiary"
								:aria-label="t('interspace', 'Delete {name}', { name: attribute.label })"
								@click="confirmDelete(attribute.label, t('interspace', 'All values of this field are deleted as well.'), () => admin.deleteAttribute(attribute.id))">
								<template #icon>
									<NcIconSvgWrapper :path="mdiDelete" />
								</template>
							</NcButton>
						</li>
					</ul>
					<NcButton variant="secondary" @click="attributeEditor = { entity }">
						<template #icon>
							<NcIconSvgWrapper :path="mdiPlus" />
						</template>
						{{ t('interspace', 'Add field for {entity}', { entity: entityName(entity) }) }}
					</NcButton>
				</div>
			</NcSettingsSection>

			<NcSettingsSection :name="t('interspace', 'Resource types')" :description="t('interspace', 'Types such as room or vehicle help users to find resources.')">
				<CatalogList kind="type" />
			</NcSettingsSection>

			<NcSettingsSection :name="t('interspace', 'Resource groups')" :description="t('interspace', 'Groups such as buildings or floors, which can be nested.')">
				<CatalogList kind="group" />
			</NcSettingsSection>
		</template>

		<ScheduleEditor v-if="scheduleEditor" v-bind="scheduleEditor" @close="scheduleEditor = null" />
		<ResourceEditor v-if="resourceEditor" v-bind="resourceEditor" @close="resourceEditor = null" />
		<AttributeEditor v-if="attributeEditor" v-bind="attributeEditor" @close="attributeEditor = null" />
		<QuotaEditor v-if="quotaEditor" v-bind="quotaEditor" @close="quotaEditor = null" />
		<AccessoryEditor v-if="accessoryEditor" v-bind="accessoryEditor" @close="accessoryEditor = null" />
		<BlackoutEditor
			v-if="blackoutEditor"
			v-bind="blackoutEditor"
			@saved="blackoutSaved"
			@close="blackoutEditor = null" />
	</div>
</template>

<style scoped>
.interspace-admin__stack {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	max-width: calc(var(--default-grid-baseline) * 150);
}

.interspace-admin__list {
	max-width: calc(var(--default-grid-baseline) * 150);
	margin: 0 0 calc(var(--default-grid-baseline) * 2);
	padding: 0;
	list-style: none;
}

.interspace-admin__item {
	display: flex;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
	border-block-end: 1px solid var(--color-border);
}

.interspace-admin__name {
	flex: 1;
	padding-block: var(--default-grid-baseline);
}

.interspace-admin__detail {
	margin-inline-start: calc(var(--default-grid-baseline) * 2);
	color: var(--color-text-maxcontrast);
}

.interspace-admin__hint {
	margin: calc(var(--default-grid-baseline) * -2) 0 0;
}

.interspace-admin__empty {
	margin: 0 0 calc(var(--default-grid-baseline) * 2);
}

.interspace-admin__swatch {
	flex: 0 0 auto;
	width: calc(var(--default-grid-baseline) * 3);
	height: calc(var(--default-grid-baseline) * 3);
	border-radius: 50%;
}

.interspace-admin__schedule {
	margin-block-end: calc(var(--default-grid-baseline) * 4);
}

.interspace-admin__schedule h3 {
	margin-block: 0 var(--default-grid-baseline);
	font-size: 1em;
	font-weight: bold;
}
</style>
