/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { defineConfig, devices } from '@playwright/test'

const desktop = { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } }
const MANAGEMENT = /management\.spec\.ts$/

/**
 * End-to-end tests against a running Nextcloud with Interspace enabled.
 * Configure with NEXTCLOUD_URL, NEXTCLOUD_USER and NEXTCLOUD_PASSWORD; see docs/development.md.
 */
export default defineConfig({
	testDir: 'tests/e2e',
	timeout: 60_000,
	retries: 0,
	reporter: [['list']],
	use: {
		baseURL: process.env.NEXTCLOUD_URL ?? 'https://app.nextcloud.orb.local',
		// Local development certificates (OrbStack, mkcert) are not in Playwright's trust store.
		ignoreHTTPSErrors: true,
		screenshot: 'only-on-failure',
		trace: 'retain-on-failure',
	},
	projects: [
		{ name: 'chromium', use: desktop, testIgnore: MANAGEMENT },
		// Creates and deletes schedules that would show up in the other tests, so it runs after them.
		{ name: 'management', use: desktop, testMatch: MANAGEMENT, dependencies: ['chromium'] },
	],
})
