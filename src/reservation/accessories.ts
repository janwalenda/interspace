/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Accessory, BookedAccessory } from '../api/types.ts'

/** How many of an accessory a reservation may book with the selected resources. */
export interface QuantityLimits {
	min: number
	/** null means no limit */
	max: number | null
}

/**
 * Accessories that go with at least one of the resources: unbound ones and those bound to them.
 *
 * @param accessories all accessories
 * @param resourceIds the selected resources
 */
export function offeredAccessories(accessories: Accessory[], resourceIds: number[]): Accessory[] {
	return accessories.filter((accessory) => accessory.resources.length === 0
		|| accessory.resources.some((binding) => resourceIds.includes(binding.resourceId)))
}

/**
 * The quantity limits of all selected resources together, capped by the stock.
 *
 * @param accessory the accessory
 * @param resourceIds the selected resources
 */
export function quantityLimits(accessory: Accessory, resourceIds: number[]): QuantityLimits {
	const bindings = accessory.resources.filter((binding) => resourceIds.includes(binding.resourceId))
	const min = Math.max(0, ...bindings.map((binding) => binding.minQuantity ?? 0))
	const maxima = bindings.map((binding) => binding.maxQuantity).filter((max): max is number => max !== null)
	if (accessory.quantity !== null) {
		maxima.push(accessory.quantity)
	}
	return { min, max: maxima.length === 0 ? null : Math.min(...maxima) }
}

/**
 * Raise quantities to the minimum the selected resources require.
 *
 * @param quantities current quantities keyed by accessory ID
 * @param accessories all accessories
 * @param resourceIds the selected resources
 */
export function withRequiredQuantities(quantities: Record<number, number>, accessories: Accessory[], resourceIds: number[]): Record<number, number> {
	const result = { ...quantities }
	for (const accessory of offeredAccessories(accessories, resourceIds)) {
		const { min } = quantityLimits(accessory, resourceIds)
		if ((result[accessory.id] ?? 0) < min) {
			result[accessory.id] = min
		}
	}
	return result
}

/**
 * The request body part for the accessories: offered ones with a quantity, ordered by ID.
 *
 * @param quantities quantities keyed by accessory ID
 * @param accessories all accessories
 * @param resourceIds the selected resources
 */
export function bookedAccessories(quantities: Record<number, number>, accessories: Accessory[], resourceIds: number[]): BookedAccessory[] {
	return offeredAccessories(accessories, resourceIds)
		.map((accessory) => ({ id: accessory.id, quantity: quantities[accessory.id] ?? 0 }))
		.filter((booked) => booked.quantity > 0)
		.sort((a, b) => a.id - b.id)
}

/**
 * Booked accessories as text, e.g. "2 × Projector, 1 × Flip chart". Unknown accessories are left out.
 *
 * @param booked what a reservation books
 * @param accessories all accessories
 */
export function accessorySummary(booked: BookedAccessory[], accessories: Accessory[]): string {
	return booked
		.map((item) => {
			const name = accessories.find((accessory) => accessory.id === item.id)?.name
			return name === undefined ? null : `${item.quantity} × ${name}`
		})
		.filter((text): text is string => text !== null)
		.join(', ')
}
