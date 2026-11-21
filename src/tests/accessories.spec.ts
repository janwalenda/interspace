/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { accessorySummary, bookedAccessories, offeredAccessories, quantityLimits, withRequiredQuantities } from '../reservation/accessories.ts'
import { accessory } from './fixtures/data.ts'

const projector = accessory({ id: 1, name: 'Projector', quantity: 3 })
const whiteboard = accessory({ id: 2, name: 'Whiteboard' })
const cable = accessory({
	id: 3,
	name: 'Cable',
	quantity: 10,
	resources: [{ resourceId: 10, minQuantity: 1, maxQuantity: 4 }, { resourceId: 11, minQuantity: 2, maxQuantity: null }],
})
const all = [projector, whiteboard, cable]

describe('accessories', () => {
	it('offers unbound accessories and those bound to a selected resource', () => {
		expect(offeredAccessories(all, [12]).map((item) => item.id)).toEqual([1, 2])
		expect(offeredAccessories(all, [12, 11]).map((item) => item.id)).toEqual([1, 2, 3])
	})

	it('combines the limits of all selected resources and the stock', () => {
		expect(quantityLimits(whiteboard, [10])).toEqual({ min: 0, max: null })
		expect(quantityLimits(projector, [10])).toEqual({ min: 0, max: 3 })
		expect(quantityLimits(cable, [10])).toEqual({ min: 1, max: 4 })
		expect(quantityLimits(cable, [10, 11])).toEqual({ min: 2, max: 4 })
		expect(quantityLimits(cable, [11])).toEqual({ min: 2, max: 10 })
	})

	it('raises quantities to what the resources require', () => {
		expect(withRequiredQuantities({ 1: 2 }, all, [11])).toEqual({ 1: 2, 3: 2 })
		expect(withRequiredQuantities({ 3: 5 }, all, [11])).toEqual({ 3: 5 })
		expect(withRequiredQuantities({}, all, [12])).toEqual({})
	})

	it('sends only offered accessories with a quantity', () => {
		expect(bookedAccessories({ 3: 2, 1: 1, 2: 0 }, all, [10])).toEqual([{ id: 1, quantity: 1 }, { id: 3, quantity: 2 }])
		// The cable does not go with resource 12, so it is left out.
		expect(bookedAccessories({ 3: 2 }, all, [12])).toEqual([])
	})

	it('describes booked accessories', () => {
		expect(accessorySummary([{ id: 1, quantity: 2 }, { id: 3, quantity: 1 }, { id: 99, quantity: 1 }], all)).toBe('2 × Projector, 1 × Cable')
		expect(accessorySummary([], all)).toBe('')
	})
})
