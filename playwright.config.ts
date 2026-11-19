/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { defineConfig, devices } from '@playwright/test'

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
	projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } } }],
})
