/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'
import type { Attribute, AttributeInput } from '../api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AttributeEditor from '../components/admin/AttributeEditor.vue'
import { useAdminStore } from '../stores/admin.ts'
import { attribute } from './fixtures/data.ts'

const api = vi.hoisted(() => ({ createAttribute: vi.fn(), updateAttribute: vi.fn() }))
vi.mock('../api/client.ts', async (importOriginal) => ({ ...(await importOriginal<object>()), api }))

let wrapper: VueWrapper | null = null

/**
 * Mount the editor into the document, where NcDialog renders.
 *
 * @param props the editor's props
 * @param props.attribute the attribute to change
 * @param props.entity what a new attribute describes
 */
async function open(props: { attribute?: Attribute, entity?: Attribute['entity'] }): Promise<VueWrapper> {
	wrapper = mount(AttributeEditor, { attachTo: document.body, props })
	await flushPromises()
	return wrapper
}

/**
 * @param editor the mounted editor
 * @param label label of the text field
 */
function textField(editor: VueWrapper, label: string) {
	const found = editor.findAllComponents(NcTextField).find((field) => String(field.props('label')).startsWith(label))
	if (!found) {
		throw new Error(`No field ${label}`)
	}
	return found
}

/**
 * Submit the dialog's form.
 */
async function submit(): Promise<void> {
	document.querySelector('form')?.dispatchEvent(new Event('submit', { cancelable: true }))
	await flushPromises()
}

describe('AttributeEditor', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		api.createAttribute.mockReset()
		api.updateAttribute.mockReset()
	})

	afterEach(() => {
		wrapper?.unmount()
		wrapper = null
	})

	it('creates a select list for the given entity', async () => {
		api.createAttribute.mockImplementation(async (input: AttributeInput) => ({ id: 9, ...input }))
		const editor = await open({ entity: 'resource_type' })

		textField(editor, 'Label').vm.$emit('update:modelValue', ' Size ')
		editor.findAllComponents(NcSelect)[1]?.vm.$emit('update:modelValue', { id: 'select', label: 'Selection list' })
		await flushPromises()
		// Select lists take options instead of a format.
		expect(editor.findAllComponents(NcTextField).some((field) => String(field.props('label')).startsWith('Format'))).toBe(false)
		editor.getComponent(NcTextArea).vm.$emit('update:modelValue', 'Small\n\n Large \n')
		await flushPromises()
		await submit()

		expect(api.createAttribute).toHaveBeenCalledWith({
			entity: 'resource_type',
			type: 'select',
			label: 'Size',
			required: false,
			pattern: null,
			options: ['Small', 'Large'],
			adminOnly: false,
			sortOrder: 0,
		})
		expect(useAdminStore().attributes.map((item) => item.label)).toEqual(['Size'])
		expect(editor.emitted('close')).toHaveLength(1)
	})

	it('changes a text field with a format and keeps its entity', async () => {
		api.updateAttribute.mockImplementation(async (id: number, input: AttributeInput) => ({ id, ...input }))
		const editor = await open({ attribute: attribute({ pattern: '^[A-Z]+$', required: true, sortOrder: 3 }) })

		expect((editor.findAllComponents(NcSelect)[0]?.props() as Record<string, unknown>).disabled).toBe(true)
		textField(editor, 'Format').vm.$emit('update:modelValue', '  ')
		textField(editor, 'Position').vm.$emit('update:modelValue', 'x')
		const switches = [...document.querySelectorAll<HTMLInputElement>('input[type="checkbox"]')]
		switches[1]?.click()
		await flushPromises()
		await submit()

		expect(api.updateAttribute).toHaveBeenCalledWith(3, {
			entity: 'reservation',
			type: 'text',
			label: 'Cost center',
			required: true,
			pattern: null,
			options: [],
			adminOnly: true,
			sortOrder: 0,
		})
	})

	it('shows server errors next to the fields', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.createAttribute.mockRejectedValue(new ApiError('Invalid input', 400, {
			message: 'Invalid input',
			errors: [{ field: 'pattern', code: 'invalid_pattern', message: 'x' }],
		}))
		const editor = await open({})
		await submit()

		expect(textField(editor, 'Format').props('helperText')).toBe('This is not a valid regular expression')
		expect(editor.emitted('close')).toBeUndefined()

		api.createAttribute.mockRejectedValue(new Error('offline'))
		await submit()
		expect(document.body.textContent).toContain('Could not save the field')
	})
})
