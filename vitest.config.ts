/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vitest/config'

export default defineConfig({
	plugins: [vue()],
	define: {
		// Provided by @nextcloud/vite-config in builds; @nextcloud/vue reads them.
		appName: JSON.stringify('interspace'),
		appVersion: JSON.stringify('test'),
	},
	test: {
		setupFiles: ['src/tests/setup.ts'],
		environment: 'jsdom',
		include: ['src/**/*.spec.ts'],
		restoreMocks: true,
		coverage: {
			provider: 'v8',
			include: ['src/**/*.{ts,vue}'],
			exclude: ['src/**/*.spec.ts', 'src/main.ts', 'src/admin.ts', 'src/env.d.ts'],
			reporter: ['text', 'lcov'],
		},
		server: {
			deps: {
				// @nextcloud/vue ships CSS imports that must be processed by Vite
				inline: [/@nextcloud\/vue/],
			},
		},
	},
})
