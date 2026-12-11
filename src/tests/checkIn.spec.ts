/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CheckIn } from '../api/types.ts'

import { describe, expect, it } from 'vitest'
import { checkInSummary } from '../reservation/checkIn.ts'

const open: CheckIn = { checkedInAt: null, checkedOutAt: null, releaseAt: null, canCheckIn: true, canCheckOut: false }

describe('checkInSummary', () => {
	it('says when the occurrence is released without check-in', () => {
		expect(checkInSummary(open, 'Europe/Berlin', 'de-DE')).toBe('Not checked in yet.')
		expect(checkInSummary({ ...open, releaseAt: '2027-01-11T09:10:00+00:00' }, 'Europe/Berlin', 'de-DE'))
			.toBe('Not checked in yet. Released at 10:10 unless somebody checks in.')
	})

	it('shows check-in and check-out times in the schedule time zone', () => {
		const checkedIn = { ...open, checkedInAt: '2027-01-11T08:55:00+00:00', canCheckIn: false, canCheckOut: true }
		expect(checkInSummary(checkedIn, 'Europe/Berlin', 'de-DE')).toBe('Checked in at 09:55')
		expect(checkInSummary({ ...checkedIn, checkedOutAt: '2027-01-11T09:20:00+00:00', canCheckOut: false }, 'Europe/Berlin', 'de-DE'))
			.toBe('Checked out at 10:20')
	})
})
