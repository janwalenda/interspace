<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
</script>

<template>
	<NcContent appName="interspace">
		<NcAppContent>
			<NcEmptyContent
				:name="t('interspace', 'Welcome to Interspace')"
				:description="t('interspace', 'Book rooms, equipment and other shared resources.')" />
		</NcAppContent>
	</NcContent>
</template>
