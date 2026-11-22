/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import type { Locator } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openAdminSettings } from './login.ts'

/**
 * Wait until a dialog has faded in, so screenshots show it settled.
 *
 * @param dialog the dialog
 */
async function settled(dialog: Locator): Promise<void> {
	await expect(dialog).toHaveCSS('opacity', '1')
}

test.beforeEach(async ({ page }) => {
	await openAdminSettings(page)
})

test('shows the administration and opens the editors', async ({ page }) => {
	for (const section of ['Schedules', 'Resources', 'Accessories', 'Custom fields', 'Resource types', 'Resource groups']) {
		await expect(page.getByRole('heading', { name: section, exact: true, level: 2 })).toBeVisible()
	}
	await page.screenshot({ path: 'test-results/admin-settings.png', fullPage: true })

	await page.getByRole('button', { name: /^Edit / }).first().click()
	const schedule = page.getByRole('dialog', { name: 'Edit schedule' })
	await expect(schedule.locator('tbody tr').first()).toBeVisible()
	await settled(schedule)
	await page.screenshot({ path: 'test-results/admin-schedule-editor.png' })
	await schedule.getByRole('button', { name: 'Cancel' }).click()
	await expect(schedule).toBeHidden()

	await page.getByRole('button', { name: /^Add resource to / }).first().click()
	const resource = page.getByRole('dialog', { name: 'New resource' })
	await expect(resource.getByText('Booking rules')).toBeVisible()
	await settled(resource)
	await page.screenshot({ path: 'test-results/admin-resource-editor.png' })
	await resource.getByRole('button', { name: 'Cancel' }).click()
	await expect(resource).toBeHidden()

	await page.getByRole('button', { name: 'Add blackout' }).click()
	const blackout = page.getByRole('dialog', { name: 'New blackout' })
	await expect(blackout.getByText('Repeat', { exact: true })).toBeVisible()
	await settled(blackout)
	await page.screenshot({ path: 'test-results/admin-blackout-editor.png' })
	await blackout.getByRole('button', { name: 'Cancel' }).click()
	await expect(blackout).toBeHidden()
})

test('creates and deletes a resource type', async ({ page }) => {
	const name = `E2E type ${Date.now()}`
	await page.getByRole('button', { name: 'Add type' }).click()
	const dialog = page.getByRole('dialog', { name: 'New resource type' })
	await dialog.getByLabel('Name').fill(name)
	await dialog.getByRole('button', { name: 'Save' }).click()
	await expect(page.getByText(name)).toBeVisible()

	await page.getByRole('button', { name: `Delete ${name}` }).click()
	await page.getByRole('dialog').getByRole('button', { name: 'Delete' }).click()
	await expect(page.getByText(name)).toHaveCount(0)
})

test('creates and deletes an accessory', async ({ page }) => {
	const name = `E2E accessory ${Date.now()}`
	await page.getByRole('button', { name: 'Add accessory' }).click()
	const dialog = page.getByRole('dialog', { name: 'New accessory' })
	await dialog.getByLabel('Name, e.g. projector').fill(name)
	await dialog.getByRole('spinbutton', { name: 'Number in stock' }).fill('3')
	await settled(dialog)
	await page.screenshot({ path: 'test-results/admin-accessory-editor.png' })
	await dialog.getByRole('button', { name: 'Save' }).click()
	await expect(dialog).toBeHidden()
	const item = page.getByRole('listitem').filter({ hasText: name })
	await expect(item).toContainText('3 in stock, with every resource')

	await page.getByRole('button', { name: `Delete ${name}` }).click()
	await page.getByRole('dialog').getByRole('button', { name: 'Delete' }).click()
	await expect(page.getByText(name)).toHaveCount(0)
})

test('creates and deletes a custom field', async ({ page }) => {
	const label = `E2E field ${Date.now()}`
	await page.getByRole('button', { name: 'Add field for Reservations' }).click()
	const dialog = page.getByRole('dialog', { name: 'New field' })
	await dialog.getByLabel('Label').fill(label)
	await dialog.getByLabel('Format as regular expression (optional)').fill('^[A-Z]{2}-[0-9]{3}$')
	await settled(dialog)
	await page.screenshot({ path: 'test-results/admin-attribute-editor.png' })
	await dialog.getByRole('button', { name: 'Save' }).click()
	await expect(dialog).toBeHidden()
	await expect(page.getByRole('listitem').filter({ hasText: label })).toContainText('Single line of text')

	await page.getByRole('button', { name: `Delete ${label}` }).click()
	await page.getByRole('dialog').getByRole('button', { name: 'Delete' }).click()
	await expect(page.getByText(label)).toHaveCount(0)
})

test('creates and deletes a quota', async ({ page }) => {
	// An unusual amount identifies the quota among others of the instance.
	const amount = String(900 + (Date.now() % 99))
	await page.getByRole('button', { name: 'Add quota' }).click()
	const dialog = page.getByRole('dialog', { name: 'New quota' })
	await dialog.getByRole('spinbutton', { name: 'At most' }).fill(amount)
	await settled(dialog)
	await page.screenshot({ path: 'test-results/admin-quota-editor.png' })
	await dialog.getByRole('button', { name: 'Save' }).click()
	await expect(dialog).toBeHidden()
	const text = `${amount} hours per week`
	await expect(page.getByRole('listitem').filter({ hasText: text })).toContainText('everybody, all resources')

	await page.getByRole('button', { name: `Delete ${text}` }).click()
	await page.getByRole('dialog').getByRole('button', { name: 'Delete' }).click()
	await expect(page.getByText(text)).toHaveCount(0)
})
