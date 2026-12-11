/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'
import type { Accessory } from '../api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import AccessoryEditor from '../components/admin/AccessoryEditor.vue'
import { generateSlots } from '../admin/forms.ts'
import { useAdminStore } from '../stores/admin.ts'
import { accessory, resource, schedule } from './fixtures/data.ts'

const api = vi.hoisted(() => ({ createAccessory: vi.fn(), updateAccessory: vi.fn() }))
vi.mock('../api/client.ts', async (importOriginal) => ({ ...(await importOriginal<object>()), api }))

let wrapper: VueWrapper | null = null

/**
 * Mount the editor into the document, where NcDialog renders.
 *
 * @param edited the accessory to change
 */
async function open(edited?: Accessory): Promise<VueWrapper> {
	wrapper = mount(AccessoryEditor, { attachTo: document.body, props: edited ? { accessory: edited } : {} })
	await flushPromises()
	return wrapper
}

/**
 * @param label visible label of the input
 * @param index which of several equally labelled inputs
 */
function input(label: string, index = 0): HTMLInputElement {
	const element = [...document.querySelectorAll('label')].filter((candidate) => candidate.textContent?.trim() === label)[index]
	const target = element?.htmlFor ? document.getElementById(element.htmlFor) : null
	if (!(target instanceof HTMLInputElement)) {
		throw new Error(`No input labelled ${label}`)
	}
	return target
}

/**
 * @param field the input
 * @param value the text to enter
 */
async function type(field: HTMLInputElement, value: string): Promise<void> {
	field.value = value
	field.dispatchEvent(new Event('input'))
	await flushPromises()
}

/**
 * Submit the dialog's form.
 */
async function submit(): Promise<void> {
	document.querySelector('form')?.dispatchEvent(new Event('submit', { cancelable: true }))
	await flushPromises()
}

describe('AccessoryEditor', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		const admin = useAdminStore()
		admin.schedules = [{ ...schedule, slots: generateSlots(480, 1080, 60) }]
		admin.resources = [resource(), resource({ id: 11, name: 'Lab' })]
		api.createAccessory.mockReset()
		api.updateAccessory.mockReset()
	})

	afterEach(() => {
		wrapper?.unmount()
		wrapper = null
	})

	it('creates a limited accessory bound to resources', async () => {
		api.createAccessory.mockImplementation(async (input: Omit<Accessory, 'id'>) => ({ id: 3, ...input }))
		const editor = await open()

		await type(input('Name, e.g. projector'), ' Beamer ')
		await type(input('Number in stock'), '4')
		editor.findComponent(NcSelect).vm.$emit('update:modelValue', [{ id: 11, label: 'Lab (Main building)' }])
		await flushPromises()
		expect(document.body.textContent).toContain('Lab (Main building)')
		await type(input('At most'), '2')
		await submit()

		expect(api.createAccessory).toHaveBeenCalledWith({
			name: 'Beamer',
			description: null,
			quantity: 4,
			resources: [{ resourceId: 11, minQuantity: null, maxQuantity: 2 }],
		})
		expect(useAdminStore().accessories.map((item) => item.name)).toEqual(['Beamer'])
		expect(editor.emitted('close')).toHaveLength(1)
	})

	it('changes an accessory to unlimited stock', async () => {
		api.updateAccessory.mockImplementation(async (id: number, input: Omit<Accessory, 'id'>) => ({ id, ...input }))
		await open(accessory({ quantity: 2, resources: [{ resourceId: 10, minQuantity: 1, maxQuantity: null }] }))

		expect(input('Name, e.g. projector').value).toBe('Projector')
		expect(input('At least').value).toBe('1')
		const limited = document.querySelector<HTMLInputElement>('input[type="checkbox"]')
		limited?.click()
		await flushPromises()
		await submit()

		expect(api.updateAccessory).toHaveBeenCalledWith(7, {
			name: 'Projector',
			description: null,
			quantity: null,
			resources: [{ resourceId: 10, minQuantity: 1, maxQuantity: null }],
		})
	})

	it('shows server errors next to the fields', async () => {
		const { ApiError } = await import('../api/client.ts')
		api.createAccessory.mockRejectedValue(new ApiError('Invalid input', 400, {
			message: 'Invalid input',
			errors: [{ field: 'resources.0.maxQuantity', code: 'min_greater_than_max', message: 'x' }],
		}))
		const editor = await open()
		await submit()

		expect(document.body.textContent).toContain('The maximum must not be smaller than the minimum')
		expect(editor.emitted('close')).toBeUndefined()

		api.createAccessory.mockRejectedValue(new Error('offline'))
		await submit()
		expect(document.body.textContent).toContain('Could not save the accessory')
	})
})
