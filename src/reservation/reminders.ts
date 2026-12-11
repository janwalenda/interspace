/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Reminders } from '../api/types.ts'

import { n, t } from '@nextcloud/l10n'

const MINUTES_PER_HOUR = 60
const MINUTES_PER_DAY = 24 * MINUTES_PER_HOUR

/** Lead times offered for reminders before the start, in minutes. */
export const BEFORE_START = [5, 15, 30, 60, 120, MINUTES_PER_DAY]
/** Lead times offered for reminders before the end, in minutes. */
export const BEFORE_END = [5, 10, 15, 30]

export interface ReminderOption {
	id: number | null
	label: string
}

/**
 * A lead time in words, e.g. "15 minutes", "2 hours" or "1 day".
 *
 * @param minutes the lead time
 */
export function leadTime(minutes: number): string {
	if (minutes > 0 && minutes % MINUTES_PER_DAY === 0) {
		return n('interspace', '%n day', '%n days', minutes / MINUTES_PER_DAY)
	}
	if (minutes > 0 && minutes % MINUTES_PER_HOUR === 0) {
		return n('interspace', '%n hour', '%n hours', minutes / MINUTES_PER_HOUR)
	}
	return n('interspace', '%n minute', '%n minutes', minutes)
}

/**
 * Choices for a reminder; a stored lead time that is not offered is kept as a choice.
 *
 * @param offered the lead times to offer
 * @param current the stored lead time
 */
export function reminderOptions(offered: number[], current: number | null): ReminderOption[] {
	const minutes = current === null || offered.includes(current) ? offered : [...offered, current].sort((a, b) => a - b)
	return [
		{ id: null, label: t('interspace', 'No reminder') },
		...minutes.map((value) => ({ id: value, label: t('interspace', '{time} before', { time: leadTime(value) }) })),
	]
}

/**
 * The reminders of a reservation in words, or an empty text without reminders.
 *
 * @param reminders the reservation's reminders
 */
export function reminderSummary(reminders: Reminders): string {
	const parts = []
	if (reminders.beforeStart !== null) {
		parts.push(t('interspace', '{time} before the start', { time: leadTime(reminders.beforeStart) }))
	}
	if (reminders.beforeEnd !== null) {
		parts.push(t('interspace', '{time} before the end', { time: leadTime(reminders.beforeEnd) }))
	}
	return parts.join(', ')
}
