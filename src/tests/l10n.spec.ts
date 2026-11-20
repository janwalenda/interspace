/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Catalog } from '../../scripts/l10n-catalog.ts'

import { describe, expect, it } from 'vitest'
import de from '../../l10n/de.json'
import deFormal from '../../l10n/de_DE.json'
import { extract, pluralKey, problems, toJavaScript } from '../../scripts/l10n-catalog.ts'

const frontend = import.meta.glob<string>(['../**/*.{vue,ts}', '!../tests/**'], { query: '?raw', import: 'default', eager: true })
const backend = import.meta.glob<string>('../../lib/**/*.php', { query: '?raw', import: 'default', eager: true })
const scripts = import.meta.glob<string>('../../l10n/*.js', { query: '?raw', import: 'default', eager: true })

const PLURAL_FORM = 'nplurals=2; plural=(n != 1);'

describe('translation catalogs', () => {
	it('finds texts in JavaScript and PHP calls', () => {
		const js = 't(\'interspace\', \'Save\') + t( \'interspace\',\n \'It\\\'s {name}\', { name }) + n(\'interspace\', \'%n room\', \'%n rooms\', 2) + t(\'other\', \'Ignored\')'
		expect(extract(js, 'js')).toEqual(['Save', 'It\'s {name}', pluralKey('%n room', '%n rooms')])
		const php = '$l->t(\'Hello %s\', [$name]); $this->l->n(\'%n day\', \'%n days\', 3); t(\'No\')'
		expect(extract(php, 'php')).toEqual(['Hello %s', '_%n day_::_%n days_'])
	})

	it('reports missing, obsolete and broken translations', () => {
		const catalog: Catalog = {
			pluralForm: PLURAL_FORM,
			translations: {
				'Hello {name}': 'Hallo {nme}',
				'Old text': 'Alter Text',
				'_%n room_::_%n rooms_': '%n Räume',
				'_%n day_::_%n days_': ['%n Tag', 'Tage'],
				Plain: ['Schlicht'],
			},
		}

		expect(problems(['Hello {name}', 'New text', '_%n room_::_%n rooms_', '_%n day_::_%n days_', 'Plain'], catalog)).toEqual({
			missing: ['New text'],
			obsolete: ['Old text'],
			placeholders: ['Hello {name}', '_%n day_::_%n days_'],
			shape: ['Plain', '_%n room_::_%n rooms_'],
		})
	})

	it('writes the browser variant in Nextcloud\'s format', () => {
		expect(toJavaScript({ pluralForm: PLURAL_FORM, translations: { Save: 'Speichern' } }))
			.toBe('OC.L10N.register(\n    "interspace",\n    {\n        "Save": "Speichern"\n    },\n"nplurals=2; plural=(n != 1);");\n')
	})

	it.each([['de', de], ['de_DE', deFormal]])('translates every text of the app into %s', (language, catalog) => {
		const keys = [
			...Object.values(frontend).flatMap((source) => extract(source, 'js')),
			...Object.values(backend).flatMap((source) => extract(source, 'php')),
		]
		expect(keys.length).toBeGreaterThan(200)
		expect(problems(keys, catalog)).toEqual({ missing: [], obsolete: [], placeholders: [], shape: [] })
		expect(scripts[`../../l10n/${language}.js`]).toBe(toJavaScript(catalog))
	})

	it('addresses people informally in de and formally in de_DE', () => {
		expect(de.translations['You may not book {resource}']).toBe('Du darfst {resource} nicht buchen')
		expect(deFormal.translations['You may not book {resource}']).toBe('Sie dürfen {resource} nicht buchen')
	})
})
