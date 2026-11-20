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

## Booking rooms from the Calendar app

Adding an Interspace room to an event in the Calendar app (or any CalDAV client) books it through
Interspace, with the same rules, permissions and approval as the booking dialog:

| What happens in the calendar | What Interspace does | The room answers |
|---|---|---|
| Room invited to an event | Creates a reservation owned by the organizer | *Accepted*, or *Tentative* if an administrator has to approve |
| Event moved or changed | Changes the reservation (all occurrences) | Accepted or Tentative again |
| Change breaks a rule (conflict, slots, notice, permission …) | Releases the room | *Declined*, and the organizer gets a mail with the reasons |
| Room removed or event deleted | Cancels the reservation | – |
| Approved, rejected or cancelled in Interspace | – | Answer updated in the organizer's calendar |

Details:

- The organizer is the Nextcloud user with the event's ORGANIZER address, so organizers need an
  email address in their Nextcloud profile.
- Recurring events become one series; RRULE, RDATE and EXDATE are supported as long as every
  occurrence starts at the same local time and lasts equally long. Endless series, all-day events and
  single occurrences that were moved are declined with a reason.
- Times are read in the time zone of the room's schedule and must fit its time slots.
- Each event and room has its own reservation series. Edit such reservations in the calendar:
  changes made in Interspace (other than approval and cancellation) are not written back.
- Interspace takes over Nextcloud's delivery to these rooms, so nothing is stored in the room's own
  CalDAV calendar and Nextcloud's automatic free/busy answer does not apply.
