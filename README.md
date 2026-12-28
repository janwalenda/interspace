# Interspace

Resource booking for Nextcloud: rooms, equipment and anything else people reserve.
Inspired by [LibreBooking](https://github.com/LibreBooking/librebooking), rebuilt as a native Nextcloud app.

Interspace uses Nextcloud's own building blocks:

- **Database** through the Nextcloud app framework (migrations, QBMapper)
- **Users and groups** from Nextcloud for authentication and permissions
- **Mail** through Nextcloud's mailer (system SMTP)
- **Calendar**: your reservations in the Calendar app, resources as rooms with free/busy (see [docs/calendar-integration.md](docs/calendar-integration.md))
- **Delegated administration**: areas with their own administrators (users or groups) who manage their schedules and rooms without being Nextcloud administrators (see [docs/permissions.md](docs/permissions.md))
- **Dashboard and notifications**: a dashboard widget with your upcoming reservations, and Nextcloud notifications for invitations, approval requests and decisions
- **OCS API** described in [openapi.json](openapi.json) (generated, see [docs/development.md](docs/development.md#openapi))

## Status

Early development. See the [milestones](https://github.com/janwalenda/interspace/milestones) for the roadmap.

## Development

See [docs/development.md](docs/development.md) for the local setup and [CONTRIBUTING.md](CONTRIBUTING.md) for the binding coding and testing standards.

## License

AGPL-3.0-or-later
