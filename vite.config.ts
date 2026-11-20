/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { createAppConfig } from '@nextcloud/vite-config'

export default createAppConfig({
	main: 'src/main.ts',
	admin: 'src/admin.ts',
}, {
	// CSS is injected by the entry script, so templates only need to load the JS bundle.
	inlineCSS: { relativeCSSInjection: true },
})
