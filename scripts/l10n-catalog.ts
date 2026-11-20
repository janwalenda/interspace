/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// Translation catalogs in Nextcloud's format: l10n/<lang>.json for PHP and l10n/<lang>.js for the
// browser. Plural entries use the key "_<singular>_::_<plural>_" and a list of forms as value.

export type Translation = string | string[]

export interface Catalog {
	translations: Record<string, Translation>
	pluralForm: string
}

export interface CatalogProblems {
	missing: string[]
	obsolete: string[]
	/** entries whose placeholders ({name}, %s, %n) differ from the source */
	placeholders: string[]
	/** plural entries with the wrong shape, or singular entries given as list */
	shape: string[]
}

const APP = 'interspace'
// A single quoted JavaScript or PHP string literal, with escapes.
const LITERAL = String.raw`'((?:[^'\\]|\\.)*)'`
const JS_SINGULAR = new RegExp(String.raw`\bt\(\s*'${APP}'\s*,\s*${LITERAL}`, 'g')
const JS_PLURAL = new RegExp(String.raw`\bn\(\s*'${APP}'\s*,\s*${LITERAL}\s*,\s*${LITERAL}`, 'g')
const PHP_SINGULAR = new RegExp(String.raw`->t\(\s*${LITERAL}`, 'g')
const PHP_PLURAL = new RegExp(String.raw`->n\(\s*${LITERAL}\s*,\s*${LITERAL}`, 'g')
const PLACEHOLDER = /\{[a-zA-Z]+\}|%[sn]|%\d+\$s/g

/**
 * @param literal the inside of a single quoted string literal
 */
function unescape(literal: string): string {
	return literal.replace(/\\(.)/g, '$1')
}

/**
 * Catalog key of a plural text.
 *
 * @param singular the singular source text
 * @param plural the plural source text
 */
export function pluralKey(singular: string, plural: string): string {
	return `_${singular}_::_${plural}_`
}

/**
 * Translatable texts of a source file.
 *
 * @param source contents of a .vue, .ts or .php file
 * @param language php for IL10N calls, js for `@nextcloud/l10n` calls
 * @return catalog keys, plural texts as pluralKey()
 */
export function extract(source: string, language: 'js' | 'php'): string[] {
	const [singular, plural] = language === 'js' ? [JS_SINGULAR, JS_PLURAL] : [PHP_SINGULAR, PHP_PLURAL]
	return [
		...[...source.matchAll(singular)].map((match) => unescape(match[1] ?? '')),
		...[...source.matchAll(plural)].map((match) => pluralKey(unescape(match[1] ?? ''), unescape(match[2] ?? ''))),
	]
}

/**
 * @param text a source text or translation
 */
function placeholders(text: string): string {
	return [...text.matchAll(PLACEHOLDER)].map((match) => match[0]).sort().join(' ')
}

/**
 * Compare a catalog with the texts used in the code.
 *
 * @param keys every catalog key in use
 * @param catalog the translations of one language
 */
export function problems(keys: Iterable<string>, catalog: Catalog): CatalogProblems {
	const used = new Set(keys)
	const result: CatalogProblems = { missing: [], obsolete: [], placeholders: [], shape: [] }
	for (const key of [...used].sort()) {
		const translation = catalog.translations[key]
		if (translation === undefined) {
			result.missing.push(key)
			continue
		}
		const plural = /^_(.*)_::_(.*)_$/s.exec(key)
		if (plural !== null) {
			if (!Array.isArray(translation) || translation.length !== 2) {
				result.shape.push(key)
			} else if (translation.some((form, index) => placeholders(form) !== placeholders(plural[index + 1] ?? ''))) {
				result.placeholders.push(key)
			}
		} else if (Array.isArray(translation)) {
			result.shape.push(key)
		} else if (placeholders(translation) !== placeholders(key)) {
			result.placeholders.push(key)
		}
	}
	result.obsolete = Object.keys(catalog.translations).filter((key) => !used.has(key)).sort()
	return result
}

/**
 * The browser variant of a catalog, as Nextcloud loads it from l10n/<lang>.js.
 *
 * @param catalog the translations of one language
 */
export function toJavaScript(catalog: Catalog): string {
	return `OC.L10N.register(\n    "${APP}",\n    ${JSON.stringify(catalog.translations, null, 4).replace(/\n/g, '\n    ')},\n${JSON.stringify(catalog.pluralForm)});\n`
}
