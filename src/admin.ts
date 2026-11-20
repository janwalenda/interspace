/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { createPinia } from 'pinia'
import { createApp } from 'vue'
import AdminSettings from './components/admin/AdminSettings.vue'

const MOUNT_SELECTOR = '#interspace-admin'

createApp(AdminSettings)
	.use(createPinia())
	.mount(MOUNT_SELECTOR)
