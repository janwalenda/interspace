<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Calendar integration

Interspace keeps its own booking core (rules, approval, permissions, conflicts) and connects it to
Nextcloud's calendar instead of storing bookings as CalDAV events.

| Where | What you see |
|---|---|
| Calendar app, own calendars | A read-only calendar **Interspace** with the reservations you own, take part in or are invited to |
| Calendar app, room suggestions | Interspace resources as **rooms** (capacity, address); hidden resources are not listed |
| Free/busy of a room | Busy during every approved or pending reservation, so meeting planners see the room as occupied |
| Subscriptions in any client | Token-based iCal feeds, see `/api/v1/calendar-tokens` |
| Mails | `.ics` attachments for new, changed, approved and cancelled reservations |

Details:

- Calendars show the last 30 days and the next 365 days.
- Room calendars are anonymized (*Reserved*); titles appear only in the calendars of people involved.
- Room visibility follows Interspace permissions: open resources are visible to everybody, restricted
  ones to the groups with access (Nextcloud administrators only if just single users have access).
- Rooms are synced into Nextcloud's room directory right after changes and by Nextcloud's hourly job.

Not yet supported: booking an Interspace room directly from a Calendar app event; the invitation is
stored by Nextcloud but bypasses Interspace rules (tracked in #51).
