/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// Nextcloud's page layout provides this element; NcContent teleports its skip links into it.
const skipActions = document.createElement('div')
skipActions.id = 'skip-actions'
document.body.appendChild(skipActions)

// jsdom lacks ResizeObserver, which some Nextcloud components (e.g. NcTimezonePicker) use.
globalThis.ResizeObserver ??= class {
	observe(): void {}
	unobserve(): void {}
	disconnect(): void {}
}
