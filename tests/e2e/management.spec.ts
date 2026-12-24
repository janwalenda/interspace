/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { OCS_HEADERS } from './api.ts'
import { adminRequest, openInterspace, testUserId } from './login.ts'

// An area administrator who is not a Nextcloud administrator sets up a schedule and a room in their
// area from the management view of the app (#57). The administrator prepares the area and removes
// everything again.

const API = '/ocs/v2.php/apps/interspace/api/v1'
const JSON_HEADERS = { ...OCS_HEADERS, 'Content-Type': 'application/json' }

/**
 * Data of an OCS response with the expected status.
 *
 * @param response the response
 * @param status expected HTTP status
 */
async function data<T>(response: Awaited<ReturnType<APIRequestContext['get']>>, status: number): Promise<T> {
	expect(response.status(), response.url()).toBe(status)
	return (await response.json() as { ocs: { data: T } }).ocs.data
}

test('an area administrator sets up a schedule and a room in their area', async ({ page, baseURL }) => {
	const admin = await adminRequest(baseURL)
	const suffix = Date.now().toString(36)
	const areaName = `E2E district ${suffix}`
	const scheduleName = `E2E office ${suffix}`
	const roomName = `E2E meeting room ${suffix}`
	const area = await data<{ id: number }>(await admin.post(`${API}/areas`, { headers: JSON_HEADERS, data: { name: areaName } }), 201)
	try {
		await data(await admin.put(`${API}/admins/area`, { headers: JSON_HEADERS, data: { scopeId: area.id, groups: [], users: [testUserId()] } }), 200)

		await openInterspace(page)
		await page.getByRole('link', { name: 'Management' }).or(page.getByRole('button', { name: 'Management' })).first().click()
		await expect(page.getByRole('heading', { name: 'Management', level: 2 })).toBeVisible()
		const tree = page.getByRole('list', { name: 'Areas' })
		await expect(tree.getByText(areaName)).toBeVisible()
		// Only app administrators may add top-level areas or delete the area itself.
		await expect(page.getByRole('button', { name: 'Add area' })).toHaveCount(0)
		await expect(page.getByRole('button', { name: `Delete ${areaName}` })).toHaveCount(0)

		await page.getByRole('button', { name: `Add schedule to ${areaName}` }).click()
		const scheduleDialog = page.getByRole('dialog', { name: 'New schedule' })
		await scheduleDialog.getByLabel('Name', { exact: true }).fill(scheduleName)
		await scheduleDialog.getByRole('button', { name: 'Save' }).click()
		await expect(scheduleDialog).toBeHidden()
		await expect(tree.getByText(scheduleName)).toBeVisible()
		// The navigation lists the new schedule right away.
		await expect(page.getByRole('link', { name: scheduleName }).or(page.getByRole('button', { name: scheduleName })).first()).toBeVisible()

		await page.getByRole('button', { name: `Add resource to ${scheduleName}` }).click()
		const resourceDialog = page.getByRole('dialog', { name: 'New resource' })
		await resourceDialog.getByLabel('Name', { exact: true }).fill(roomName)
		await resourceDialog.getByRole('button', { name: 'Save' }).click()
		await expect(resourceDialog).toBeHidden()
		await expect(tree.getByText(roomName)).toBeVisible()
		await page.screenshot({ path: 'test-results/management.png', fullPage: true })

		// The new schedule can be opened for booking.
		await page.getByRole('link', { name: scheduleName }).or(page.getByRole('button', { name: scheduleName })).first().click()
		await expect(page.locator('.schedule-view__title')).toHaveText(scheduleName)
	} finally {
		const schedules = await data<{ id: number, areaId: number | null }[]>(await admin.get(`${API}/schedules`, { headers: OCS_HEADERS }), 200)
		const resources = await data<{ id: number, scheduleId: number }[]>(await admin.get(`${API}/resources`, { headers: OCS_HEADERS }), 200)
		for (const schedule of schedules.filter((candidate) => candidate.areaId === area.id)) {
			for (const resource of resources.filter((candidate) => candidate.scheduleId === schedule.id)) {
				await admin.delete(`${API}/resources/${resource.id}`, { headers: OCS_HEADERS })
			}
			await admin.delete(`${API}/schedules/${schedule.id}`, { headers: OCS_HEADERS })
		}
		expect((await admin.delete(`${API}/areas/${area.id}`, { headers: OCS_HEADERS })).status()).toBe(204)
		await admin.dispose()
	}
})
