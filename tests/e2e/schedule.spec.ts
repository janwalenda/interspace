/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { expect, test } from '@playwright/test'
import { book, cancel, freeSlot } from './api.ts'
import { openInterspace } from './login.ts'

const user = process.env.NEXTCLOUD_USER ?? 'admin'
const password = process.env.NEXTCLOUD_PASSWORD ?? ''

test.use({ httpCredentials: { username: user, password, send: 'always' } })

test('shows schedules, the occupancy grid and reservation details', async ({ page, request }) => {
	await openInterspace(page)
	// A reservation of its own in the days the schedule shows first, so the test does not depend on the date.
	const { resource, slot } = await freeSlot(request, { firstSchedule: true })
	const title = `E2E schedule ${Date.now()}`
	const reservationId = await book(request, resource.id, slot, title)

	try {
		await page.reload()
		const navigation = page.getByRole('navigation', { name: 'Schedules' })
		await expect(navigation).toBeVisible()
		await expect(page.locator('.schedule-view__title')).not.toBeEmpty()
		await expect(page.locator('.day-grid').first()).toBeVisible()
		const booking = page.locator('.day-grid__booking', { hasText: title })
		await expect(booking).toBeVisible()
		await page.screenshot({ path: 'test-results/schedule-view.png', fullPage: true })

		await booking.click()
		const sidebar = page.locator('.app-sidebar')
		await expect(sidebar.getByRole('heading', { name: title })).toBeInViewport()
		await expect(sidebar).toContainText('Booked by')
		await page.screenshot({ path: 'test-results/reservation-sidebar.png' })
	} finally {
		await cancel(request, reservationId)
	}
})
