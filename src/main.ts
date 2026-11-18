/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { createPinia } from 'pinia'
import { createApp } from 'vue'
import App from './App.vue'

const MOUNT_SELECTOR = '#interspace'

createApp(App)
	.use(createPinia())
	.mount(MOUNT_SELECTOR)
