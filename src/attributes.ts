/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ApiErrorBody, Attribute, AttributeEntity, AttributeType, AttributeValues } from './api/types.ts'

import { getCanonicalLocale, t } from '@nextcloud/l10n'
import { errorText } from './api/messages.ts'

const FIELD_PREFIX = 'attributes.'

/**
 * The attributes of one kind of entity that the user may see, in display order.
 *
 * @param attributes all attributes
 * @param entity the kind of entity
 * @param isAdmin whether admin-only attributes are shown
 */
export function attributesFor(attributes: Attribute[], entity: AttributeEntity, isAdmin: boolean): Attribute[] {
	return attributes
		.filter((attribute) => attribute.entity === entity && (isAdmin || !attribute.adminOnly))
		.sort((a, b) => a.sortOrder - b.sortOrder || a.label.localeCompare(b.label))
}

/**
 * Error messages per attribute ID from a validation error response.
 *
 * @param body the error body of a failed request
 */
export function attributeErrors(body: ApiErrorBody | null): Record<number, string> {
	const errors: Record<number, string> = {}
	for (const error of body?.errors ?? []) {
		if (error.field.startsWith(FIELD_PREFIX)) {
			const id = Number(error.field.slice(FIELD_PREFIX.length))
			errors[id] ??= errorText(error)
		}
	}
	return errors
}

/**
 * Values to send: only the given attributes, with empty texts as null.
 *
 * @param values the edited values
 * @param attributes the attributes shown in the form
 */
export function attributeInput(values: AttributeValues, attributes: Attribute[]): AttributeValues {
	const input: AttributeValues = {}
	for (const attribute of attributes) {
		const value = values[attribute.id] ?? null
		input[attribute.id] = typeof value === 'string' && value.trim() === '' ? null : value
	}
	return input
}

/**
 * A value as text for display, or null if it is not set.
 *
 * @param attribute the attribute
 * @param value its value
 */
export function attributeText(attribute: Attribute, value: string | boolean | null | undefined): string | null {
	if (value === null || value === undefined || value === '' || value === false) {
		return null
	}
	if (attribute.type === 'checkbox') {
		return t('interspace', 'Yes')
	}
	if (attribute.type === 'date' && typeof value === 'string') {
		return new Intl.DateTimeFormat(getCanonicalLocale(), { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(`${value}T00:00:00Z`))
	}
	return String(value)
}

/**
 * @param entity a kind of entity
 */
export function entityName(entity: AttributeEntity): string {
	switch (entity) {
		case 'reservation': return t('interspace', 'Reservations')
		case 'resource': return t('interspace', 'Resources')
		case 'resource_type': return t('interspace', 'Resource types')
	}
}

/**
 * @param type a kind of attribute
 */
export function typeName(type: AttributeType): string {
	switch (type) {
		case 'text': return t('interspace', 'Single line of text')
		case 'multiline': return t('interspace', 'Text with several lines')
		case 'select': return t('interspace', 'Selection list')
		case 'checkbox': return t('interspace', 'Checkbox')
		case 'date': return t('interspace', 'Date')
	}
}
