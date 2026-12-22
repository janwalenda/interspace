/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Area } from '../api/types.ts'

/** An area with its depth for indented display. */
export interface AreaRow {
	area: Area
	/** 0 for areas without a visible parent */
	depth: number
}

/**
 * The areas as a depth-first list, children after their parent in display order. Areas whose parent
 * is not in the list (because the user does not administer it) are shown at the top level.
 *
 * @param areas areas ordered by sort order and name, as the server returns them
 */
export function areaRows(areas: Area[]): AreaRow[] {
	const known = new Set(areas.map((area) => area.id))
	const children = new Map<number | null, Area[]>()
	for (const area of areas) {
		const parent = area.parentId !== null && known.has(area.parentId) ? area.parentId : null
		children.set(parent, [...(children.get(parent) ?? []), area])
	}
	const rows: AreaRow[] = []
	const seen = new Set<number>()
	const visit = (parent: number | null, depth: number): void => {
		for (const area of children.get(parent) ?? []) {
			if (!seen.has(area.id)) {
				seen.add(area.id)
				rows.push({ area, depth })
				visit(area.id, depth + 1)
			}
		}
	}
	visit(null, 0)
	return rows
}

/**
 * The area and everything below it, which cannot become its parent.
 *
 * @param areas all known areas
 * @param id ID of the area
 */
export function descendantIds(areas: Area[], id: number): Set<number> {
	const result = new Set<number>([id])
	let grown = true
	while (grown) {
		grown = false
		for (const area of areas) {
			if (area.parentId !== null && result.has(area.parentId) && !result.has(area.id)) {
				result.add(area.id)
				grown = true
			}
		}
	}
	return result
}
