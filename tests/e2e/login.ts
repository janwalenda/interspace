/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import type { APIRequestContext, Page } from '@playwright/test'

import { request, test } from '@playwright/test'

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

/**
 * User ID of the test user who is not an administrator.
 */
export function testUserId(): string {
	return user
}

/**
 * An API context signed in as the Nextcloud administrator, for preparing and removing test data.
 * Skips the test when no administrator password is configured.
 *
 * @param baseURL the Nextcloud URL from the test configuration
 */
export async function adminRequest(baseURL: string | undefined): Promise<APIRequestContext> {
	test.skip(adminPassword === '', 'Set NEXTCLOUD_ADMIN_PASSWORD to prepare data as an administrator')
	// Send the credentials right away: Nextcloud does not ask for them with a Basic challenge.
	const authorization = `Basic ${Buffer.from(`${adminUser}:${adminPassword}`).toString('base64')}`
	return request.newContext({
		...(baseURL === undefined ? {} : { baseURL }),
		ignoreHTTPSErrors: true,
		extraHTTPHeaders: { Authorization: authorization },
	})
}
