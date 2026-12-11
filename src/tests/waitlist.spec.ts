/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { RuleViolation } from '../api/types.ts'

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { conflictingResourceIds, joinWaitlist, waitableResourceIds } from '../reservation/waitlist.ts'
import { resource } from './fixtures/data.ts'

const api = vi.hoisted(() => ({ joinWaitlist: vi.fn() }))
vi.mock('../api/client.ts', async (importOriginal) => ({ ...(await importOriginal<object>()), api }))

/**
 * @param overrides fields that differ from a conflict on resource 10
 */
function violation(overrides: Partial<RuleViolation> = {}): RuleViolation {
	return { code: 'conflict', message: 'Room A is already booked at this time', resourceId: 10, start: null, parameters: {}, ...overrides }
}

describe('waitlist', () => {
	beforeEach(() => api.joinWaitlist.mockReset())

	it('only offers resources the user may book', () => {
		const resources = [resource(), resource({ id: 11, access: 'view' }), resource({ id: 12, access: 'view', isAdmin: true }), resource({ id: 13 })]

		expect(waitableResourceIds([10, 11, 12], resources)).toEqual([10, 12])
		expect(waitableResourceIds([99], resources)).toEqual([])
	})

	it('offers the waitlist only when booked times stand in the way', () => {
		expect(conflictingResourceIds([])).toEqual([])
		expect(conflictingResourceIds([violation(), violation({ start: '2027-01-12T09:00:00+00:00' }), violation({ resourceId: 11 })])).toEqual([10, 11])
		expect(conflictingResourceIds([violation(), violation({ code: 'quota_exceeded', resourceId: null })])).toEqual([])
		expect(conflictingResourceIds([violation({ resourceId: null })])).toEqual([])
	})

	it('joins the waitlist of every resource', async () => {
		api.joinWaitlist.mockResolvedValue({ id: 1 })

		await joinWaitlist([10, 11], '2027-01-11T09:00:00+00:00', '2027-01-11T10:00:00+00:00')

		expect(api.joinWaitlist.mock.calls).toEqual([
			[10, '2027-01-11T09:00:00+00:00', '2027-01-11T10:00:00+00:00'],
			[11, '2027-01-11T09:00:00+00:00', '2027-01-11T10:00:00+00:00'],
		])
	})
})
