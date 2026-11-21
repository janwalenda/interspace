/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { attributeErrors, attributeInput, attributesFor, attributeText, entityName, typeName } from '../attributes.ts'
import { attribute } from './fixtures/data.ts'

const costCenter = attribute({ sortOrder: 2 })
const internal = attribute({ id: 4, label: 'Internal note', adminOnly: true, sortOrder: 1 })
const agenda = attribute({ id: 5, label: 'Agenda', type: 'multiline', sortOrder: 2 })
const floor = attribute({ id: 6, entity: 'resource', label: 'Floor', type: 'select', options: ['Ground'] })

describe('attributes', () => {
	it('picks the attributes of an entity in display order', () => {
		const all = [costCenter, internal, agenda, floor]

		expect(attributesFor(all, 'reservation', false).map((item) => item.label)).toEqual(['Agenda', 'Cost center'])
		expect(attributesFor(all, 'reservation', true).map((item) => item.label)).toEqual(['Internal note', 'Agenda', 'Cost center'])
		expect(attributesFor(all, 'resource', false).map((item) => item.label)).toEqual(['Floor'])
	})

	it('reads errors per attribute', () => {
		expect(attributeErrors({
			message: 'Invalid input',
			errors: [
				{ field: 'title', code: 'required', message: 'x' },
				{ field: 'attributes.3', code: 'pattern_mismatch', message: 'x' },
				{ field: 'attributes.3', code: 'required', message: 'x' },
				{ field: 'attributes.6', code: 'invalid_option', message: 'x' },
			],
		})).toEqual({ 3: 'This value does not have the expected format', 6: 'Choose one of the options' })
		expect(attributeErrors(null)).toEqual({})
	})

	it('sends the shown attributes with empty texts cleared', () => {
		expect(attributeInput({ 3: '  ', 5: 'Talk', 6: 'Ground', 7: true }, [costCenter, agenda, attribute({ id: 7, type: 'checkbox' }), attribute({ id: 8 })]))
			.toEqual({ 3: null, 5: 'Talk', 7: true, 8: null })
	})

	it('shows values as text', () => {
		expect(attributeText(costCenter, 'AB-123')).toBe('AB-123')
		expect(attributeText(attribute({ type: 'checkbox' }), true)).toBe('Yes')
		expect(attributeText(attribute({ type: 'checkbox' }), false)).toBeNull()
		expect(attributeText(attribute({ type: 'date' }), '2027-01-31')).toMatch(/2027/)
		expect(attributeText(costCenter, undefined)).toBeNull()
		expect(attributeText(costCenter, '')).toBeNull()
	})

	it('names entities and kinds of fields', () => {
		expect(['reservation', 'resource', 'resource_type'].map((entity) => entityName(entity as 'reservation'))).toEqual(['Reservations', 'Resources', 'Resource types'])
		expect(typeName('text')).toBe('Single line of text')
		expect(typeName('multiline')).toBe('Text with several lines')
		expect(typeName('select')).toBe('Selection list')
		expect(typeName('checkbox')).toBe('Checkbox')
		expect(typeName('date')).toBe('Date')
	})
})
