<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Permission model

Interspace separates **who manages** things (administrators) from **who books** them (resource
permissions). Both are checked in `OCA\Interspace\Service\PermissionService`; controllers call its
`require*` methods and never decide on their own.

## Administration

Administrator rights hang on a tree and are inherited downwards:

```
app
└─ area                (interspace_areas, nested up to AreaTree::MAX_DEPTH = 6 levels)
   └─ sub-area …
      └─ schedule      (schedules.area_id, nullable)
         └─ resource
```

An administrator of a node administers everything below it. Schedules without an area belong only
to the app administrators, so installations without areas behave exactly as before.

### Assignments

`interspace_admins` stores one row per assignment: `scope` (`AdminScope`: app, schedule, resource,
area), `scope_id` (null for app) and the principal, either a Nextcloud group or a single user
(`principal_type` 2 or 1, `principal_id`). Users named directly let a district name its person in
charge without asking the Nextcloud administrator for a group first.

- Nextcloud administrators are always app administrators, in addition to the assigned principals.
- `setAdmins()` replaces all assignments of one scope atomically, rejects unknown users and groups
  (`unknown_user`, `unknown_group`) and logs added and removed principals with the actor at level
  info.
- Deleting a user or group removes its assignments (`UserDeletedListener`, `GroupDeletedListener`);
  deleting an area, schedule or resource removes the assignments of that scope.

### What each administrator may do

| Action | Needed right |
|---|---|
| Edit an area's name, description, position | admin of the area |
| Create or delete an area, move it to another parent | admin of the parent (old and new parent when moving); top level: app admin |
| Create or delete a schedule | admin of its area; without an area: app admin |
| Move a schedule to another area | admin of both areas |
| Edit a schedule, manage its resources | admin of the schedule (or above) |
| Edit a resource, its permissions, approve reservations | admin of the resource (or above) |
| Read or set administrators of a scope | admin of that scope or one above it |
| App administrators, settings, resource types, resource groups, quotas | app admin only |

Areas only group things for management. They never grant booking access.

### Loading once per request

`PermissionService` loads the area tree, the schedule → area map and a user's assignments
(`AdminGrants`) once and keeps them for the request. Code that changes areas, schedules or
assignments calls `forget()`; integration tests call it in `setUp()` and `tearDown()`.

`AreaTree` is a pure value object: `path()`, `isWithin()`, `subtree()`, and the checks
`checkNewChild()` / `checkMove()` that reject unknown parents, cycles and trees deeper than
`MAX_DEPTH` (`InvalidAreaTreeException` with `unknown_parent`, `area_cycle`, `area_too_deep`).

## Booking

Booking access is set per resource (`interspace_permissions`) for users and groups with the levels
view and book; the highest matching level wins. Resources without any permission row are open to
every signed-in user, hidden resources only to their administrators. Administrators of a resource
can always view and book it.

## API and frontend

- `GET /api/v1/me` returns `isAppAdmin`, `canManage` and the ids of administered areas, schedules
  and resources; the frontend shows the **Management** navigation entry when `canManage` is true.
- `GET/POST/PUT/DELETE /api/v1/areas` manage areas; responses carry `canEdit` and `canDelete` for
  the current user.
- `GET/PUT /api/v1/admins/{scope}` read and replace the administrators of a scope
  (`app`, `area`, `schedule`, `resource`), with `groups` and `users`.
