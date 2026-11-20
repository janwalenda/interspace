/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { expect, test } from '@playwright/test'
import { openInterspace } from './login.ts'

test.beforeEach(async ({ page }) => {
	await openInterspace(page)
})

test('books a free slot, shows it in the schedule and cancels it again', async ({ page }) => {
	const title = `E2E booking ${Date.now()}`
	await expect(page.locator('.day-grid').first()).toBeVisible()

	// The last free cell lies furthest in the future, so minimum notice rules do not get in the way.
	await page.locator('.day-grid__free').last().click()
	const dialog = page.getByRole('dialog', { name: 'New reservation' })
	await expect(dialog).toBeVisible()
	await dialog.getByLabel('Title').fill(title)
	await dialog.getByLabel('Invite guests by email').fill('e2e-guest@example.com')
	await dialog.getByLabel('Invite guests by email').press('Enter')
	await expect(dialog).toContainText('e2e-guest@example.com')
	await page.screenshot({ path: 'test-results/reservation-dialog.png' })
	await dialog.getByRole('button', { name: 'Book' }).click()
	await expect(dialog).toBeHidden()

	const booking = page.locator('.day-grid__booking', { hasText: title })
	await expect(booking).toBeVisible()
	await booking.click()
	const sidebar = page.locator('.app-sidebar')
	await expect(sidebar.getByRole('heading', { name: title })).toBeInViewport()
	await expect(sidebar).toContainText('e2e-guest@example.com')
	await page.screenshot({ path: 'test-results/reservation-booked.png' })

	await sidebar.getByRole('button', { name: 'Cancel reservation' }).click()
	const confirm = page.getByRole('dialog', { name: 'Cancel reservation' })
	await confirm.getByRole('button', { name: 'Cancel reservation' }).click()
	await expect(booking).toHaveCount(0)
})
