/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { expect, test } from '@playwright/test'

const user = process.env.NEXTCLOUD_USER ?? 'admin'
const password = process.env.NEXTCLOUD_PASSWORD ?? ''

test.beforeEach(async ({ page }) => {
	test.skip(password === '', 'Set NEXTCLOUD_PASSWORD to run end-to-end tests')
	await page.goto('/login')
	await page.locator('#user').fill(user)
	await page.locator('#password').fill(password)
	await page.locator('#password').press('Enter')
	await page.waitForURL(/\/apps\//)
})

test('shows schedules, the occupancy grid and reservation details', async ({ page }) => {
	await page.goto('/apps/interspace/')

	const navigation = page.getByRole('navigation', { name: 'Schedules' })
	await expect(navigation).toBeVisible()
	await expect(page.locator('.schedule-view__title')).not.toBeEmpty()
	await expect(page.locator('.day-grid').first()).toBeVisible()
	await page.screenshot({ path: 'test-results/schedule-view.png', fullPage: true })

	const booking = page.locator('.day-grid__booking').first()
	await expect(booking).toBeVisible()
	const title = (await booking.textContent())?.trim() ?? ''
	await booking.click()
	const sidebar = page.locator('.app-sidebar')
	await expect(sidebar.getByRole('heading', { name: title })).toBeInViewport()
	await expect(sidebar).toContainText('Booked by')
	await page.screenshot({ path: 'test-results/reservation-sidebar.png' })
})
