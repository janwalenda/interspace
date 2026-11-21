/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AttributeValues } from '../api/types.ts'

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AttributeFields from '../components/AttributeFields.vue'
import { attribute } from './fixtures/data.ts'

const attributes = [
	attribute({ id: 1, label: 'Cost center', required: true }),
	attribute({ id: 2, label: 'Agenda', type: 'multiline' }),
	attribute({ id: 3, label: 'Catering', type: 'select', options: ['Coffee', 'Lunch'] }),
	attribute({ id: 4, label: 'Recorded', type: 'checkbox' }),
	attribute({ id: 5, label: 'Invoice date', type: 'date' }),
]

/**
 * @param values the current values
 * @param errors error messages keyed by attribute ID
 */
function mountFields(values: AttributeValues, errors: Record<number, string> = {}) {
	return mount(AttributeFields, { props: { attributes, modelValue: values, errors } })
}

describe('AttributeFields', () => {
	it('shows a field per kind with the current values', () => {
		const fields = mountFields({ 1: 'AB-123', 2: 'Talk', 3: 'Lunch', 4: true, 5: '2027-01-31' })

		expect(fields.findComponent(NcTextField).props('label')).toBe('Cost center (required)')
		expect(fields.findComponent(NcTextField).props('modelValue')).toBe('AB-123')
		expect(fields.findComponent(NcTextArea).props('modelValue')).toBe('Talk')
		expect((fields.findComponent(NcSelect).props() as Record<string, unknown>).modelValue).toBe('Lunch')
		expect(fields.findComponent(NcCheckboxRadioSwitch).props('modelValue')).toBe(true)
		const date = fields.findComponent(NcDateTimePickerNative).props('modelValue') as Date
		expect([date.getFullYear(), date.getMonth() + 1, date.getDate()]).toEqual([2027, 1, 31])
	})

	it('reports changes as new values', async () => {
		const fields = mountFields({})

		fields.findComponent(NcTextField).vm.$emit('update:modelValue', 'CD-456')
		fields.findComponent(NcTextArea).vm.$emit('update:modelValue', 'Line')
		fields.findComponent(NcSelect).vm.$emit('update:modelValue', 'Coffee')
		fields.findComponent(NcCheckboxRadioSwitch).vm.$emit('update:modelValue', true)
		fields.findComponent(NcDateTimePickerNative).vm.$emit('update:modelValue', new Date(2027, 1, 3))
		fields.findComponent(NcDateTimePickerNative).vm.$emit('update:modelValue', null)

		// Without a parent the component keeps its own copy, so each update carries all changes so far.
		const updates = (fields.emitted('update:modelValue') ?? []).map(([values]) => values)
		expect(updates).toHaveLength(6)
		expect(updates[4]).toEqual({ 1: 'CD-456', 2: 'Line', 3: 'Coffee', 4: true, 5: '2027-02-03' })
		expect(updates[5]).toEqual({ 1: 'CD-456', 2: 'Line', 3: 'Coffee', 4: true, 5: null })
	})

	it('shows errors next to the fields', () => {
		const fields = mountFields({}, { 1: 'This field is required', 3: 'Choose one of the options', 4: 'Must be checked', 5: 'Enter a valid date' })

		expect(fields.findComponent(NcTextField).props('helperText')).toBe('This field is required')
		for (const text of ['Choose one of the options', 'Must be checked', 'Enter a valid date']) {
			expect(fields.text()).toContain(text)
		}
	})

	it('renders nothing without attributes', () => {
		expect(mount(AttributeFields, { props: { attributes: [], modelValue: {} } }).html()).toBe('<!--v-if-->')
	})
})
