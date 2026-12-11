/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Resource, RuleViolation, WaitlistEntry } from '../api/types.ts'

import { api } from '../api/client.ts'

/**
 * Resources among the given ones that the user may book, so they can wait for them.
 *
 * @param resourceIds IDs of the booked resources
 * @param resources resources the user can see
 */
export function waitableResourceIds(resourceIds: number[], resources: Resource[]): number[] {
	return resources
		.filter((resource) => resourceIds.includes(resource.id) && (resource.access === 'book' || resource.isAdmin))
		.map((resource) => resource.id)
}

/**
 * Resources to wait for after a booking failed, or none if anything but a booked time stood in the way.
 *
 * @param violations the broken booking rules
 */
export function conflictingResourceIds(violations: RuleViolation[]): number[] {
	if (violations.length === 0 || violations.some((violation) => violation.code !== 'conflict' || violation.resourceId === null)) {
		return []
	}
	return [...new Set(violations.map((violation) => violation.resourceId as number))]
}

/**
 * Wait for a booked time on each of the resources.
 *
 * @param resourceIds resources to wait for
 * @param start start of the time (ISO 8601)
 * @param end end of the time (ISO 8601)
 */
export function joinWaitlist(resourceIds: number[], start: string, end: string): Promise<WaitlistEntry[]> {
	return Promise.all(resourceIds.map((resourceId) => api.joinWaitlist(resourceId, start, end)))
}
