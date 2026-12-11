/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CheckIn } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { formatTime } from '../utils/dates.ts'

/**
 * The check-in status of an occurrence in words.
 *
 * @param checkIn the occurrence's check-in status
 * @param timeZone time zone to show times in
 * @param locale BCP 47 locale, defaults to the Nextcloud user locale
 */
export function checkInSummary(checkIn: CheckIn, timeZone: string, locale?: string): string {
	const time = (iso: string) => formatTime(iso, timeZone, locale)
	if (checkIn.checkedOutAt !== null) {
		return t('interspace', 'Checked out at {time}', { time: time(checkIn.checkedOutAt) })
	}
	if (checkIn.checkedInAt !== null) {
		return t('interspace', 'Checked in at {time}', { time: time(checkIn.checkedInAt) })
	}
	if (checkIn.releaseAt !== null) {
		return t('interspace', 'Not checked in yet. Released at {time} unless somebody checks in.', { time: time(checkIn.releaseAt) })
	}
	return t('interspace', 'Not checked in yet.')
}
