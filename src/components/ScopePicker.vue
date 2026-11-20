<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { ChangeScope } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'

const scope = defineModel<ChangeScope>({ required: true })

const choices: { value: ChangeScope, label: string }[] = [
	{ value: 'this', label: t('interspace', 'Only this occurrence') },
	{ value: 'future', label: t('interspace', 'This and all following occurrences') },
	{ value: 'all', label: t('interspace', 'All occurrences') },
]
</script>

<template>
	<fieldset class="scope-picker">
		<legend>{{ t('interspace', 'Apply to') }}</legend>
		<NcCheckboxRadioSwitch
			v-for="choice in choices"
			:key="choice.value"
			v-model="scope"
			:value="choice.value"
			type="radio"
			name="change-scope">
			{{ choice.label }}
		</NcCheckboxRadioSwitch>
	</fieldset>
</template>

<style scoped>
.scope-picker {
	margin: 0;
	padding: 0;
	border: none;
}

.scope-picker legend {
	margin-block-end: var(--default-grid-baseline);
	font-weight: bold;
}
</style>
