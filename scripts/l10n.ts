/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// Usage: node scripts/l10n.ts check|build
//   check  every text in src/ and lib/ is translated in each l10n/*.json, nothing is left over
//   build  write l10n/<lang>.js from l10n/<lang>.json

import type { Catalog } from './l10n-catalog.ts'

import { readdirSync, readFileSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import { extract, problems, toJavaScript } from './l10n-catalog.ts'

const ROOT = join(import.meta.dirname, '..')
const L10N = join(ROOT, 'l10n')

/**
 * Files below a directory, recursively.
 *
 * @param directory absolute path
 * @param extensions file extensions to keep
 * @param skip directory names to leave out
 */
function files(directory: string, extensions: string[], skip: string[] = []): string[] {
	return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
		const path = join(directory, entry.name)
		if (entry.isDirectory()) {
			return skip.includes(entry.name) ? [] : files(path, extensions, skip)
		}
		return extensions.some((extension) => entry.name.endsWith(extension)) ? [path] : []
	})
}

/**
 * Every catalog key used by the frontend and the backend.
 */
function usedKeys(): Set<string> {
	return new Set([
		...files(join(ROOT, 'src'), ['.vue', '.ts'], ['tests']).flatMap((path) => extract(readFileSync(path, 'utf8'), 'js')),
		...files(join(ROOT, 'lib'), ['.php']).flatMap((path) => extract(readFileSync(path, 'utf8'), 'php')),
	])
}

const languages = readdirSync(L10N).filter((name) => name.endsWith('.json')).map((name) => name.slice(0, -'.json'.length))
const catalogs = new Map(languages.map((language) => [language, JSON.parse(readFileSync(join(L10N, `${language}.json`), 'utf8')) as Catalog]))

if (process.argv[2] === 'build') {
	for (const [language, catalog] of catalogs) {
		writeFileSync(join(L10N, `${language}.js`), toJavaScript(catalog))
	}
	process.stdout.write(`Wrote ${languages.map((language) => `l10n/${language}.js`).join(', ')}\n`)
} else if (process.argv[2] === 'check') {
	const keys = usedKeys()
	let failed = false
	for (const [language, catalog] of catalogs) {
		for (const [kind, entries] of Object.entries(problems(keys, catalog))) {
			for (const entry of entries) {
				process.stderr.write(`${language}: ${kind}: ${entry}\n`)
				failed = true
			}
		}
		if (readFileSync(join(L10N, `${language}.js`), 'utf8') !== toJavaScript(catalog)) {
			process.stderr.write(`${language}: l10n/${language}.js is outdated, run "npm run l10n:build"\n`)
			failed = true
		}
	}
	process.stdout.write(`${keys.size} texts, languages: ${languages.join(', ')}\n`)
	process.exitCode = failed ? 1 : 0
} else {
	process.stderr.write('Usage: node scripts/l10n.ts check|build\n')
	process.exitCode = 2
}
