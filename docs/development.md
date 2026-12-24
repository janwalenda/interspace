<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Development environment

## Requirements

- Docker (OrbStack or Docker Desktop)
- Node.js 24 and npm 11
- PHP 8.2+ with Composer, **or** use `scripts/composer-docker.sh` which runs Composer in Docker

## Run the app in a Docker Nextcloud

1. Use any Nextcloud 34 Docker Compose setup (official `nextcloud:34` image).
2. Copy [`dev/docker-compose.override.yml`](../dev/docker-compose.override.yml) next to its `docker-compose.yml`
   and set `INTERSPACE_REPO` in its `.env` to the path of this repository.
   The override mounts the repository as `custom_apps/interspace` and adds Mailpit.
3. If host ports collide with other projects, extend the local override, for example:

   ```yaml
   services:
     app:
       ports: !reset []   # reach Nextcloud through the OrbStack domain instead
   ```

4. Start and enable the app:

   ```sh
   docker compose up -d
   npm ci && npm run build          # in this repository
   composer install                 # or: scripts/composer-docker.sh install
   docker compose exec --user www-data app php occ app:enable interspace
   ```

5. Open Nextcloud; *Interspace* appears in the app navigation.

## Mail

Point Nextcloud's mail server at Mailpit so booking mails are caught locally:

```sh
docker compose exec --user www-data app php occ config:system:set mail_smtpmode --value smtp
docker compose exec --user www-data app php occ config:system:set mail_smtphost --value mailpit
docker compose exec --user www-data app php occ config:system:set mail_smtpport --value 1025 --type integer
docker compose exec --user www-data app php occ config:system:set mail_from_address --value nextcloud
docker compose exec --user www-data app php occ config:system:set mail_domain --value interspace.local
# the admin needs an email address for the "send test email" button
docker compose exec --user www-data app php occ user:setting admin settings email admin@interspace.local
```

Verify with *Administration settings → Basic settings → Send email*; the message appears in Mailpit.

The Mailpit UI is at <http://localhost:8025>.

## Background jobs

Reminders (and later auto-release) run as Nextcloud background jobs, so the instance needs cron or
webcron. To run one at once while developing:

```sh
docker compose exec --user www-data app php occ background-job:list --class='OCA\Interspace\BackgroundJob\SendReminders'
docker compose exec --user www-data app php occ background-job:execute <id> --force-execute
```

## Integration tests

Integration tests run inside the Nextcloud container against its configured database:

```sh
docker compose exec --user www-data -w /var/www/html/custom_apps/interspace app \
  php vendor/bin/phpunit -c phpunit.integration.xml
```

Outside Docker, set `NEXTCLOUD_ROOT` to the Nextcloud installation and run `composer test:integration`.

## OpenAPI

`openapi.json` describes every OCS endpoint. It is generated from the controllers' PHPDoc and
`lib/ResponseDefinitions.php` with [openapi-extractor](https://github.com/nextcloud/openapi-extractor):

```sh
scripts/composer-docker.sh openapi
```

Run it after changing a controller or a response type and commit the result: CI fails when
`openapi.json` is out of date. Maps keyed by IDs cannot be described as JSON objects, so the API sends
them as lists (for example custom attribute values as `[{attributeId, value}]`).

## End-to-end tests

Playwright drives a real Chromium against a running Nextcloud with Interspace enabled and some data
(at least one schedule with a reservation and a bookable resource with free slots in the coming days).
The booking test creates a reservation and cancels it again, so the test account receives the usual mails.
The CalDAV test (`caldav.spec.ts`) invites a room from an event in the test user's calendar
(`NEXTCLOUD_CALENDAR`, default `personal`); the test user needs an email address for that.

Nextcloud's welcome wizard covers the page for accounts that never saw it. Mark it as seen for the test account once:

```sh
docker compose exec --user www-data app php occ user:setting <user> firstrunwizard show "$(docker compose exec --user www-data app php occ status --output=json | jq -r .versionstring)"
```

Then run the tests:

```sh
npx playwright install chromium   # once
NEXTCLOUD_URL=https://app.nextcloud.orb.local NEXTCLOUD_USER=admin NEXTCLOUD_PASSWORD=… npm run test:e2e
```

The administration tests sign in as a Nextcloud administrator given by `NEXTCLOUD_ADMIN_USER` and
`NEXTCLOUD_ADMIN_PASSWORD`; they create and delete a resource type. Without `NEXTCLOUD_PASSWORD` the
booking tests are skipped, without `NEXTCLOUD_ADMIN_PASSWORD` the administration tests. Screenshots land in `test-results/`.

## Frontend development

`npm run watch` rebuilds `js/` on change; reload the browser to pick up the new bundle.
