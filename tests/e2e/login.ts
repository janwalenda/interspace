/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import type { Page } from '@playwright/test'

import { test } from '@playwright/test'

const user = process.env.NEXTCLOUD_USER ?? 'admin'
const password = process.env.NEXTCLOUD_PASSWORD ?? ''

/**
 * Sign in and open Interspace. Skips the test when no password is configured.
 *
 * @param page the browser page
 */
export async function openInterspace(page: Page): Promise<void> {
	test.skip(password === '', 'Set NEXTCLOUD_PASSWORD to run end-to-end tests')
	await page.goto('/login')
	await page.locator('#user').fill(user)
	await page.locator('#password').fill(password)
	await page.locator('#password').press('Enter')
	await page.waitForURL(/\/apps\//)
	await page.goto('/apps/interspace/')
}
