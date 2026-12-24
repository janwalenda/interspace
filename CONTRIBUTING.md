<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Contributing to Interspace

These rules are binding for every change. CI enforces most of them; reviewers enforce the rest.

## Workflow

1. Every change starts from a GitHub issue with acceptance criteria.
2. Branch from `main`: `feat/<issue>-<slug>`, `fix/<issue>-<slug>`, `docs/…`, `ci/…`, `chore/…`.
3. Commit with [Conventional Commits](https://www.conventionalcommits.org/) (`feat:`, `fix:`, `docs:`, `test:`, `ci:`, `chore:`, `refactor:`).
4. Open a PR that references the issue (`Closes #n`) and describes how it was verified.
5. Merge (squash) only when CI is green. There is no branch protection on the private repo, so this is a hard convention.

## Architecture

```
lib/
├── AppInfo/      Application bootstrap and DI registration
├── Controller/   Thin HTTP/OCS layer: input mapping, authorization, response
├── Service/      Business logic and transactions
├── Db/           Entities and QBMapper classes, no business logic
├── Domain/       Pure domain code (recurrence, validation rules, time slots), no Nextcloud dependencies
├── Listener/     Event listeners (mail, cleanup)
└── Migration/    Database migrations
```

- Controllers never talk to mappers directly; services never return HTTP responses.
- `lib/Domain` must not import `OCP\` so it stays testable without a server.
- Use only the public `OCP\` API, never `OC\` internals.
- Users, groups and mail come from Nextcloud (`IUserManager`, `IGroupManager`, `IMailer`).

## PHP

- `declare(strict_types=1);` and an SPDX header in every file.
- Full types on parameters, return values and properties. Psalm runs at level 1 with no baseline.
- Classes are `final` unless designed for extension. Value objects are `readonly`.
- No magic numbers or strings: use enums and class constants.
- Dependencies via constructor injection only.
- Mark classes used only by Nextcloud (controllers, listeners, `Application`) with `@psalm-api` instead of suppressing issues.
- Prefer `#[Attribute]` routing and `#[OpenAPI]` annotations on controllers.
- After changing a controller or `lib/ResponseDefinitions.php`, run `composer openapi` and commit the updated `openapi.json`; CI fails on drift.

## Frontend

- Vue 3 Composition API with `<script setup lang="ts">`, Pinia for state.
- TypeScript strict (see `tsconfig.json`), no `any`.
- Use `@nextcloud/vue` components and `@nextcloud/l10n` for every user-facing string.
- Accessible by default: keyboard operable, labelled controls.

## Translations

- Every visible text goes through `t('interspace', …)` / `n('interspace', …)` in the frontend and `IL10N::t()` / `n()` in PHP.
  ESLint (`vue/no-bare-strings-in-template`) rejects bare texts in templates.
- Server errors are shown via their stable `code` (`src/api/messages.ts`), never by their English `message`.
- German ships in `l10n/de.json` (informal "du") and `l10n/de_DE.json` (formal "Sie"). After changing texts, update both
  files and run `npm run l10n:build`; `npm run l10n:check` (part of `npm run lint` and the Vitest suite) fails on
  missing, left over or placeholder-mismatched entries.

## Tests

No new logic is merged without tests.

| Kind | Location | Runs |
|---|---|---|
| PHP unit | `tests/Unit` | without Nextcloud, OCP from `nextcloud/ocp` stubs |
| PHP integration | `tests/Integration` | inside a Nextcloud installation (SQLite, MariaDB, PostgreSQL in CI) |
| Frontend | `src/**/*.spec.ts` | Vitest with jsdom |

- One test class per production class; one rule class → one test class.
- Declare `#[CoversClass]` for the classes under test and `#[UsesClass]` for every other production class a test executes; CI fails on undeclared code when collecting coverage.
- Our classes are `final` and are not mocked. Pure logic is unit-tested; services and controllers are tested in the integration suite against a real Nextcloud. Only `OCP\` interfaces (e.g. `IMailer`) are mocked.
- Bump the app version in `appinfo/info.xml` when adding migrations or routes; Nextcloud caches attribute routes per app version.
- Use data providers for edge cases (time zones, DST, month ends, leap years).
- Tests must be deterministic: inject clocks (`OCP\AppFramework\Utility\ITimeFactory` / `Psr\Clock\ClockInterface`), never call `time()` in production code.

## Commands

| Task | Command |
|---|---|
| All PHP checks | `composer qa` (or `scripts/composer-docker.sh qa` without local PHP) |
| Fix PHP style | `composer cs:fix` |
| Unit tests with coverage (strict coverage metadata, as in CI) | build `dev/php-tools.Dockerfile` once, then `COMPOSER_IMAGE=interspace-php-tools scripts/composer-docker.sh test:unit -- --coverage-text` |
| PHP integration tests | see [docs/development.md](docs/development.md) |
| Frontend lint / types / tests | `npm run lint`, `npm run typecheck`, `npm run test` |
| Build frontend | `npm run build` (or `npm run watch`) |
