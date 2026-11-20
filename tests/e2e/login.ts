/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import type { Page } from '@playwright/test'

import { test } from '@playwright/test'

const user = process.env.NEXTCLOUD_USER ?? 'admin'
const password = process.env.NEXTCLOUD_PASSWORD ?? ''

const adminUser = process.env.NEXTCLOUD_ADMIN_USER ?? 'admin'
const adminPassword = process.env.NEXTCLOUD_ADMIN_PASSWORD ?? ''

/**
 * Sign in to Nextcloud.
 *
 * @param page the browser page
 * @param name user name
 * @param secret password
 */
async function signIn(page: Page, name: string, secret: string): Promise<void> {
	await page.goto('/login')
	await page.locator('#user').fill(name)
	await page.locator('#password').fill(secret)
	await page.locator('#password').press('Enter')
	await page.waitForURL(/\/apps\//)
}

/**
 * Sign in and open Interspace. Skips the test when no password is configured.
 *
 * @param page the browser page
 */
export async function openInterspace(page: Page): Promise<void> {
	test.skip(password === '', 'Set NEXTCLOUD_PASSWORD to run end-to-end tests')
	await signIn(page, user, password)
	await page.goto('/apps/interspace/')
}

/**
 * Sign in as a Nextcloud administrator and open the Interspace settings.
 * Skips the test when no administrator password is configured.
 *
 * @param page the browser page
 */
export async function openAdminSettings(page: Page): Promise<void> {
	test.skip(adminPassword === '', 'Set NEXTCLOUD_ADMIN_PASSWORD to run the administration tests')
	await signIn(page, adminUser, adminPassword)
	await page.goto('/settings/admin/interspace')
}
