<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Notes for AI coding agents

Interspace is a Nextcloud 34 app that rebuilds LibreBooking's resource booking on Nextcloud's
database, users/groups and mailer. Follow [CONTRIBUTING.md](CONTRIBUTING.md); it is binding.

Essentials:

- Work issue by issue; one branch and one PR per issue, merge only with green CI.
- Run `composer qa`, `npm run lint`, `npm run typecheck`, `npm run test` before pushing.
- Never add a Psalm baseline or suppress issues globally; fix the cause or use a targeted, commented annotation.
- Never use private `OC\` APIs. Keep `lib/Domain` free of `OCP\` imports.
- Reference for behaviour: LibreBooking's validation rules (`lib/Application/Reservation/Validation/`),
  recurrence (`Domain/RepeatOptions.php`) and schema (`database_schema/`).
- TypeScript stays on 6.x until typescript-eslint and vue-tsc support TypeScript 7.
