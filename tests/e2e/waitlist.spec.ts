/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { expect, request as requestContext, test } from '@playwright/test'
import { book, cancel, freeSlot, OCS_HEADERS } from './api.ts'
import { openInterspace } from './login.ts'

const user = process.env.NEXTCLOUD_USER ?? 'admin'
const password = process.env.NEXTCLOUD_PASSWORD ?? ''
const adminUser = process.env.NEXTCLOUD_ADMIN_USER ?? 'admin'
const adminPassword = process.env.NEXTCLOUD_ADMIN_PASSWORD ?? ''

test.use({ httpCredentials: { username: user, password, send: 'always' } })

test('waits for a time somebody else booked until it is cancelled', async ({ page, request, baseURL }) => {
	test.skip(password === '' || adminPassword === '', 'Set NEXTCLOUD_PASSWORD and NEXTCLOUD_ADMIN_PASSWORD to run end-to-end tests')
	test.skip(adminUser === user, 'Needs a second account (NEXTCLOUD_ADMIN_USER) that books the time')
	const admin = await requestContext.newContext({ ...(baseURL === undefined ? {} : { baseURL }), ignoreHTTPSErrors: true, httpCredentials: { username: adminUser, password: adminPassword, send: 'always' } })
	const { resource, slot } = await freeSlot(request)
	const reservationId = await book(admin, resource.id, slot, `E2E waitlist ${Date.now()}`)
	let cancelled = false

	try {
		const joined = await request.post('/ocs/v2.php/apps/interspace/api/v1/waitlist', {
			headers: { ...OCS_HEADERS, 'Content-Type': 'application/json' },
			data: { resourceId: resource.id, start: slot.start, end: slot.end },
		})
		expect(joined.status(), 'joining the waitlist').toBe(200)

		await openInterspace(page)
		await page.getByRole('link', { name: 'Waitlist' }).or(page.getByRole('button', { name: 'Waitlist' })).first().click()
		const dialog = page.getByRole('dialog', { name: 'Waitlist' })
		await expect(dialog).toContainText(resource.name)
		await page.screenshot({ path: 'test-results/waitlist-dialog.png' })
		await dialog.getByRole('button', { name: 'Close' }).first().click()

		await cancel(admin, reservationId)
		cancelled = true
		// Cancelling tells everybody waiting right away and removes their entries.
		const entries = await request.get('/ocs/v2.php/apps/interspace/api/v1/waitlist', { headers: OCS_HEADERS })
		expect((await entries.json() as { ocs: { data: unknown[] } }).ocs.data).toEqual([])
	} finally {
		if (!cancelled) {
			await cancel(admin, reservationId)
		}
		await admin.dispose()
	}
})
