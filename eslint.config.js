/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { recommended } from '@nextcloud/eslint-config'

export default [
	...recommended,
	{
		ignores: ['js/', 'css/', 'vendor/', 'coverage/', 'l10n/'],
	},
	{
		// Every visible text goes through t() or n(), so it can be translated (see docs/development.md).
		files: ['src/**/*.vue'],
		rules: {
			'vue/no-bare-strings-in-template': ['error', {
				attributes: { '/.+/': ['title', 'aria-label', 'aria-placeholder', 'aria-description', 'placeholder', 'label', 'text', 'description', 'inputLabel', 'helperText', 'subname', 'message'] },
				directives: ['v-text'],
			}],
		},
	},
]
