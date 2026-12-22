/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Resource, RuleViolation, ValidationError } from './types.ts'

import { getCanonicalLocale, n, t } from '@nextcloud/l10n'
import { ApiError } from './client.ts'

// The server describes problems with stable codes and English messages. These helpers show them in
// the user's language and fall back to the English message for codes they do not know.

/**
 * A validation error of a single field, in the user's language.
 *
 * @param error the error as returned by the server
 */
export function errorText(error: ValidationError): string {
	switch (error.code) {
		case 'required': return t('interspace', 'This field is required')
		case 'invalid_length': return t('interspace', 'This text is too long')
		case 'invalid_type':
		case 'invalid': return t('interspace', 'This value is not valid')
		case 'out_of_range': return t('interspace', 'This value is out of range')
		case 'end_before_start': return t('interspace', 'The end must be after the start')
		case 'invalid_email': return t('interspace', 'Enter a valid email address')
		case 'invalid_recurrence': return t('interspace', 'Check the repetition: it needs an end and an interval between 1 and 99')
		case 'duplicate': return error.field.startsWith('options')
			? t('interspace', 'This option is listed more than once')
			: t('interspace', 'This person is listed more than once')
		case 'owner_as_participant': return t('interspace', 'You take part anyway and do not need to add yourself')
		case 'mixed_schedules': return t('interspace', 'All resources must belong to the same schedule')
		case 'min_greater_than_max': return t('interspace', 'The maximum must not be smaller than the minimum')
		case 'invalid_color': return t('interspace', 'Choose a color like #0082c9')
		case 'unknown_timezone': return t('interspace', 'Unknown time zone')
		case 'overlapping_slots': return t('interspace', 'Time slots must not overlap')
		case 'invalid_slot': return t('interspace', 'A time slot must end after it starts')
		case 'pattern_mismatch': return t('interspace', 'This value does not have the expected format')
		case 'invalid_option': return t('interspace', 'Choose one of the options')
		case 'invalid_date': return t('interspace', 'Enter a valid date')
		case 'line_break': return t('interspace', 'Enter a single line')
		case 'invalid_pattern': return t('interspace', 'This is not a valid regular expression')
		case 'options_required': return t('interspace', 'Enter at least one option')
		case 'already_free': return t('interspace', 'This time is free, you can book it right away')
		case 'already_started': return t('interspace', 'This time has already started')
		case 'waitlist_full': return t('interspace', 'You are already waiting for too many times')
		case 'immutable': return t('interspace', 'This cannot be changed anymore')
		case 'cycle': return t('interspace', 'A group cannot be placed inside itself or one of its subgroups')
		case 'area_cycle': return t('interspace', 'An area cannot be placed inside itself or one of its sub-areas')
		case 'area_too_deep': return t('interspace', 'Areas cannot be nested this deep')
		case 'unknown_user':
		case 'unknown_group':
		case 'unknown_principal': return t('interspace', 'This user or group does not exist')
		case 'unknown_resource':
		case 'unknown_accessory':
		case 'unknown_attribute':
		case 'unknown_parent':
		case 'unknown_reference':
		case 'unknown_scope': return t('interspace', 'This entry does not exist anymore')
		default: return error.message
	}
}

/**
 * A broken booking rule, in the user's language.
 *
 * @param violation the violation as returned by the server
 * @param resources resources to take names from
 * @param timeZone time zone to show the affected date in
 */
export function violationText(violation: RuleViolation, resources: Resource[], timeZone: string): string {
	const resource = resources.find((candidate) => candidate.id === violation.resourceId)?.name ?? t('interspace', 'The resource')
	const count = Number(violation.parameters.minutes ?? violation.parameters.max ?? violation.parameters.quantity ?? 0)
	const accessory = String(violation.parameters.accessory ?? '')
	const problem = ((): string => {
		switch (violation.code) {
			case 'conflict': return t('interspace', '{resource} is already booked at this time', { resource })
			case 'quota_exceeded': return quotaText(violation.parameters)
			case 'blackout': return t('interspace', '{resource} is not available: {reason}', { resource, reason: String(violation.parameters.title ?? '') })
			case 'in_past': return t('interspace', 'The reservation starts in the past')
			case 'multi_day_not_allowed': return t('interspace', '{resource} cannot be booked across several days', { resource })
			case 'not_permitted': return t('interspace', 'You may not book {resource}', { resource })
			case 'resource_unavailable': return t('interspace', '{resource} cannot be booked at the moment', { resource })
			case 'slot_not_bookable': return t('interspace', '{resource} cannot be booked during this time', { resource })
			case 'not_aligned_to_slots': return t('interspace', 'The reservation must start and end at the time slots of {resource}', { resource })
			case 'too_many_participants': return n('interspace', '{resource} allows at most %n participant', '{resource} allows at most %n participants', count, { resource })
			case 'duration_too_short': return n('interspace', '{resource} must be booked for at least %n minute', '{resource} must be booked for at least %n minutes', count, { resource })
			case 'duration_too_long': return n('interspace', '{resource} can be booked for at most %n minute', '{resource} can be booked for at most %n minutes', count, { resource })
			case 'notice_too_short': return n('interspace', '{resource} must be booked at least %n minute in advance', '{resource} must be booked at least %n minutes in advance', count, { resource })
			case 'accessory_not_offered': return t('interspace', '{accessory} cannot be booked with these resources', { accessory })
			case 'accessory_too_few': return t('interspace', '{resource} needs at least {count} × {accessory}', { resource, accessory, count })
			case 'accessory_too_many': return t('interspace', '{resource} allows at most {count} × {accessory}', { resource, accessory, count })
			case 'accessory_unavailable': return count === 0
				? t('interspace', '{accessory} is fully booked at this time', { accessory })
				: n('interspace', 'Only %n × {accessory} is available at this time', 'Only %n × {accessory} are available at this time', count, { accessory })
			case 'notice_too_long': return n('interspace', '{resource} can be booked at most %n minute in advance', '{resource} can be booked at most %n minutes in advance', count, { resource })
			default: return violation.message
		}
	})()
	if (violation.start === null) {
		return problem
	}
	const date = new Intl.DateTimeFormat(getCanonicalLocale(), { timeZone, dateStyle: 'medium', timeStyle: 'short' }).format(new Date(violation.start))
	return t('interspace', '{problem} (on {date})', { problem, date })
}

/**
 * A broken quota, e.g. "You can book at most 8 hours per week".
 *
 * @param parameters amount, unit and period of the quota
 */
function quotaText(parameters: Record<string, number | string>): string {
	const amount = Number(parameters.amount ?? 0)
	const key = `${parameters.unit}:${parameters.period}`
	switch (key) {
		case 'hours:day': return n('interspace', 'You can book at most %n hour per day', 'You can book at most %n hours per day', amount)
		case 'hours:week': return n('interspace', 'You can book at most %n hour per week', 'You can book at most %n hours per week', amount)
		case 'hours:month': return n('interspace', 'You can book at most %n hour per month', 'You can book at most %n hours per month', amount)
		case 'hours:year': return n('interspace', 'You can book at most %n hour per year', 'You can book at most %n hours per year', amount)
		case 'reservations:day': return n('interspace', 'You can make at most %n reservation per day', 'You can make at most %n reservations per day', amount)
		case 'reservations:week': return n('interspace', 'You can make at most %n reservation per week', 'You can make at most %n reservations per week', amount)
		case 'reservations:month': return n('interspace', 'You can make at most %n reservation per month', 'You can make at most %n reservations per month', amount)
		default: return n('interspace', 'You can make at most %n reservation per year', 'You can make at most %n reservations per year', amount)
	}
}

/**
 * Why a request failed, in the user's language.
 *
 * @param error what the request threw
 * @param fallback text for failures without a more specific explanation
 */
export function failureText(error: unknown, fallback: string): string {
	if (error instanceof ApiError) {
		if (error.status === 403) {
			return t('interspace', 'You are not allowed to do this')
		}
		if (error.status === 404) {
			return t('interspace', 'This entry does not exist anymore')
		}
		const first = error.body?.errors?.[0]
		if (first !== undefined) {
			return errorText(first)
		}
	}
	return fallback
}
