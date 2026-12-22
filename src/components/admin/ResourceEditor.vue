<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Admins, Permission, Resource, ResourceInput, ResourceStatus } from '../../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcColorPicker from '@nextcloud/vue/components/NcColorPicker'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AttributeFields from '../AttributeFields.vue'
import AdminPicker from './AdminPicker.vue'
import PermissionEditor from './PermissionEditor.vue'
import { cleanResource, newResource, resourceInputOf } from '../../admin/forms.ts'
import { api, ApiError } from '../../api/client.ts'
import { failureText } from '../../api/messages.ts'
import { attributeErrors, attributeInput, attributesFor } from '../../attributes.ts'
import { fieldErrors } from '../../reservation/form.ts'
import { useAdminStore } from '../../stores/admin.ts'

type NumberField = 'minDuration' | 'maxDuration' | 'minNotice' | 'maxNotice' | 'bufferTime' | 'maxParticipants' | 'sortOrder'

interface Option<T> {
	id: T
	label: string
}

const props = defineProps<{
	/** the resource to change; a new one is created without it */
	resource?: Resource
	/** schedule of a new resource */
	scheduleId?: number
}>()

const emit = defineEmits<{
	close: []
}>()

const admin = useAdminStore()
const form = ref<ResourceInput>(props.resource ? resourceInputOf(props.resource) : newResource(props.scheduleId ?? admin.sortedSchedules[0]?.id ?? 0))
const permissions = ref<Permission[]>([])
const admins = ref<Admins>({ groups: [], users: [] })
const errors = ref<Record<string, string>>({})
const errorsByAttribute = ref<Record<number, string>>({})
const resourceAttributes = computed(() => attributesFor(admin.attributes, 'resource', true))
const failure = ref('')
const saving = ref(false)

/**
 * Two-way binding of a select to an ID field of the form.
 *
 * @param options the choices
 * @param read the current ID
 * @param write store a new ID
 */
function selection<T>(options: () => Option<T>[], read: () => T | null, write: (id: T | null) => void) {
	return computed<Option<T> | null>({
		get: () => options().find((option) => option.id === read()) ?? null,
		set: (option) => write(option?.id ?? null),
	})
}

const scheduleOptions = computed(() => admin.sortedSchedules.map((schedule) => ({ id: schedule.id, label: schedule.name })))
const typeOptions = computed(() => admin.types.map((type) => ({ id: type.id, label: type.name })))
const groupOptions = computed(() => admin.groups.map((group) => ({ id: group.id, label: group.name })))
const statusOptions = computed<Option<ResourceStatus>[]>(() => [
	{ id: 'available', label: t('interspace', 'Available') },
	{ id: 'unavailable', label: t('interspace', 'Unavailable (shown, not bookable)') },
	{ id: 'hidden', label: t('interspace', 'Hidden (only administrators see it)') },
])
const schedule = selection(() => scheduleOptions.value, () => form.value.scheduleId, (id) => {
	form.value.scheduleId = id ?? form.value.scheduleId
})
const type = selection(() => typeOptions.value, () => form.value.typeId, (id) => {
	form.value.typeId = id
})
const group = selection(() => groupOptions.value, () => form.value.groupId, (id) => {
	form.value.groupId = id
})
const status = selection(() => statusOptions.value, () => form.value.status, (id) => {
	form.value.status = id ?? 'available'
})

const numberFields = computed<{ field: NumberField, label: string }[]>(() => [
	{ field: 'minDuration', label: t('interspace', 'Minimum duration (minutes)') },
	{ field: 'maxDuration', label: t('interspace', 'Maximum duration (minutes)') },
	{ field: 'minNotice', label: t('interspace', 'Book at least … minutes ahead') },
	{ field: 'maxNotice', label: t('interspace', 'Book at most … minutes ahead') },
	{ field: 'bufferTime', label: t('interspace', 'Buffer between reservations (minutes)') },
	{ field: 'maxParticipants', label: t('interspace', 'Maximum participants') },
	{ field: 'sortOrder', label: t('interspace', 'Position in lists') },
])

onMounted(async () => {
	if (props.resource) {
		try {
			const [currentPermissions, currentAdmins] = await Promise.all([api.permissions(props.resource.id), api.admins('resource', props.resource.id)])
			permissions.value = currentPermissions
			admins.value = { groups: currentAdmins.groups, users: currentAdmins.users }
		} catch {
			failure.value = t('interspace', 'Could not load who may use this resource')
		}
	}
})

/**
 * @param field a numeric field of the form
 * @param value the entered text
 */
function setNumber(field: NumberField, value: string | number): void {
	form.value[field] = value === '' ? null : Number(value)
}

/**
 * Save the resource, then who may use and administer it.
 */
async function save(): Promise<void> {
	saving.value = true
	errors.value = {}
	errorsByAttribute.value = {}
	failure.value = ''
	try {
		const saved = await admin.saveResource(props.resource?.id ?? null, { ...cleanResource(form.value), attributes: attributeInput(form.value.attributes, resourceAttributes.value) })
		if (props.resource || permissions.value.length > 0) {
			await admin.savePermissions(saved.id, permissions.value)
		}
		if (props.resource || admins.value.groups.length > 0 || admins.value.users.length > 0) {
			await admin.saveAdmins('resource', saved.id, admins.value)
		}
		emit('close')
	} catch (error) {
		if (error instanceof ApiError && (error.body?.errors?.length ?? 0) > 0) {
			errors.value = fieldErrors(error.body)
			errorsByAttribute.value = attributeErrors(error.body)
		} else {
			failure.value = failureText(error, t('interspace', 'Could not save the resource'))
		}
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<NcDialog
		:name="resource ? t('interspace', 'Edit resource') : t('interspace', 'New resource')"
		size="large"
		isForm
		:open="true"
		@update:open="(open) => !open && emit('close')"
		@submit="save">
		<div class="resource-editor">
			<NcNoteCard v-if="failure" type="error" :text="failure" />

			<div class="resource-editor__row">
				<NcTextField
					v-model="form.name"
					:label="t('interspace', 'Name')"
					:error="errors.name !== undefined"
					:helperText="errors.name ?? ''"
					required />
				<NcSelect
					v-model="schedule"
					:options="scheduleOptions"
					:inputLabel="t('interspace', 'Schedule')"
					:clearable="false" />
			</div>
			<div class="resource-editor__row">
				<NcSelect
					v-model="type"
					:options="typeOptions"
					:inputLabel="t('interspace', 'Type')"
					:placeholder="t('interspace', 'None')" />
				<NcSelect
					v-model="group"
					:options="groupOptions"
					:inputLabel="t('interspace', 'Group')"
					:placeholder="t('interspace', 'None')" />
				<NcTextField
					:modelValue="form.location ?? ''"
					:label="t('interspace', 'Location')"
					@update:modelValue="(value) => form.location = String(value)" />
			</div>
			<NcTextArea
				:modelValue="form.description ?? ''"
				:label="t('interspace', 'Description')"
				resize="vertical"
				@update:modelValue="(value) => form.description = value" />
			<div class="resource-editor__row resource-editor__row--center">
				<NcColorPicker
					:modelValue="form.color ?? undefined"
					clearable
					@update:modelValue="(color) => form.color = color ?? null">
					<NcButton variant="secondary">
						<template #icon>
							<span class="resource-editor__swatch" :style="{ backgroundColor: form.color ?? 'transparent' }" />
						</template>
						{{ form.color ? t('interspace', 'Color {color}', { color: form.color }) : t('interspace', 'Choose color') }}
					</NcButton>
				</NcColorPicker>
				<NcSelect
					v-model="status"
					:options="statusOptions"
					:inputLabel="t('interspace', 'Status')"
					:clearable="false" />
				<NcTextField
					v-if="form.status !== 'available'"
					:modelValue="form.statusReason ?? ''"
					:label="t('interspace', 'Reason, shown to users')"
					@update:modelValue="(value) => form.statusReason = String(value)" />
			</div>

			<fieldset class="resource-editor__group">
				<legend>{{ t('interspace', 'Booking rules') }}</legend>
				<p class="resource-editor__hint">
					{{ t('interspace', 'Leave a field empty for no limit.') }}
				</p>
				<div class="resource-editor__grid">
					<NcTextField
						v-for="item in numberFields"
						:key="item.field"
						:modelValue="form[item.field] ?? ''"
						type="number"
						:label="item.label"
						:error="errors[item.field] !== undefined"
						:helperText="errors[item.field] ?? ''"
						@update:modelValue="(value) => setNumber(item.field, value)" />
				</div>
				<NcCheckboxRadioSwitch v-model="form.requiresApproval" type="switch">
					{{ t('interspace', 'Reservations need approval by an administrator') }}
				</NcCheckboxRadioSwitch>
				<NcCheckboxRadioSwitch v-model="form.allowMultiDay" type="switch">
					{{ t('interspace', 'Reservations may span several days') }}
				</NcCheckboxRadioSwitch>
				<NcCheckboxRadioSwitch v-model="form.requiresCheckIn" type="switch">
					{{ t('interspace', 'People have to check in when they arrive') }}
				</NcCheckboxRadioSwitch>
				<NcTextField
					v-if="form.requiresCheckIn"
					:modelValue="form.autoReleaseAfter ?? ''"
					type="number"
					min="1"
					:label="t('interspace', 'Release after … minutes without check-in')"
					:error="errors.autoReleaseAfter !== undefined"
					:helperText="errors.autoReleaseAfter ?? t('interspace', 'Leave empty to keep reservations nobody checked in to.')"
					@update:modelValue="(value) => form.autoReleaseAfter = value === '' ? null : Number(value)" />
			</fieldset>

			<fieldset v-if="resourceAttributes.length > 0" class="resource-editor__group">
				<legend>{{ t('interspace', 'Additional information') }}</legend>
				<AttributeFields v-model="form.attributes" :attributes="resourceAttributes" :errors="errorsByAttribute" />
			</fieldset>

			<fieldset class="resource-editor__group">
				<legend>{{ t('interspace', 'Access') }}</legend>
				<PermissionEditor v-model="permissions" />
				<AdminPicker v-model="admins" :label="t('interspace', 'People and groups who administer this resource and approve its reservations')" />
			</fieldset>
		</div>

		<template #actions>
			<NcButton variant="tertiary" @click="emit('close')">
				{{ t('interspace', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" type="submit" :disabled="saving">
				{{ t('interspace', 'Save') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style scoped>
.resource-editor {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding-block-end: calc(var(--default-grid-baseline) * 2);
}

.resource-editor__row {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: calc(var(--default-grid-baseline) * 3);
}

.resource-editor__row > * {
	flex: 1 1 calc(var(--default-grid-baseline) * 45);
}

.resource-editor__row--center {
	align-items: center;
}

.resource-editor__grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(calc(var(--default-grid-baseline) * 60), 1fr));
	gap: calc(var(--default-grid-baseline) * 3);
}

.resource-editor__group {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	margin: 0;
	padding: 0;
	border: none;
}

.resource-editor__group legend {
	margin-block-end: var(--default-grid-baseline);
	font-weight: bold;
}

.resource-editor__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.resource-editor__swatch {
	display: inline-block;
	width: calc(var(--default-grid-baseline) * 4);
	height: calc(var(--default-grid-baseline) * 4);
	border: 1px solid var(--color-border-dark);
	border-radius: 50%;
}
</style>
