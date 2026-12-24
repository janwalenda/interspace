<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace;

/**
 * Shapes of the OCS API responses, used by Psalm and the OpenAPI extractor.
 *
 * @psalm-type InterspaceViolation = array{
 *     code: string,
 *     message: string,
 *     resourceId: int|null,
 *     start: string|null,
 *     parameters: array<string, int|string>,
 * }
 *
 * @psalm-type InterspaceError = array{
 *     message: string,
 *     errors?: list<array{field: string, code: string, message: string}>,
 *     violations?: list<InterspaceViolation>,
 * }
 *
 * @psalm-type InterspaceAttributeValue = array{
 *     attributeId: int,
 *     value: string|bool,
 * }
 *
 * @psalm-type InterspaceAttributeValues = list<InterspaceAttributeValue>
 *
 * @psalm-type InterspaceAttribute = array{
 *     id: int,
 *     entity: string,
 *     type: string,
 *     label: string,
 *     required: bool,
 *     pattern: string|null,
 *     options: list<string>,
 *     adminOnly: bool,
 *     sortOrder: int,
 * }
 *
 * @psalm-type InterspaceSlot = array{
 *     weekday: int|null,
 *     startMinute: int,
 *     endMinute: int,
 *     bookable: bool,
 *     label: string|null,
 * }
 *
 * @psalm-type InterspaceSchedule = array{
 *     id: int,
 *     areaId: int|null,
 *     name: string,
 *     description: string|null,
 *     timezone: string,
 *     weekStart: int,
 *     daysVisible: int,
 * }
 *
 * @psalm-type InterspaceScheduleDetails = InterspaceSchedule&array{slots: list<InterspaceSlot>}
 *
 * @psalm-type InterspaceGeneratedSlot = array{
 *     start: string,
 *     end: string,
 *     bookable: bool,
 *     label: string|null,
 * }
 *
 * @psalm-type InterspaceResource = array{
 *     id: int,
 *     scheduleId: int,
 *     typeId: int|null,
 *     groupId: int|null,
 *     name: string,
 *     description: string|null,
 *     location: string|null,
 *     status: string,
 *     statusReason: string|null,
 *     minDuration: int|null,
 *     maxDuration: int|null,
 *     minNotice: int|null,
 *     maxNotice: int|null,
 *     bufferTime: int|null,
 *     maxParticipants: int|null,
 *     allowMultiDay: bool,
 *     requiresApproval: bool,
 *     requiresCheckIn: bool,
 *     autoReleaseAfter: int|null,
 *     color: string|null,
 *     sortOrder: int|null,
 *     access: string|null,
 *     isAdmin: bool,
 *     attributes: InterspaceAttributeValues,
 * }
 *
 * @psalm-type InterspacePermission = array{
 *     type: string,
 *     id: string,
 *     level: string,
 * }
 *
 * @psalm-type InterspaceResourceType = array{
 *     id: int,
 *     name: string,
 *     description: string|null,
 *     attributes: InterspaceAttributeValues,
 * }
 *
 * @psalm-type InterspaceResourceGroup = array{
 *     id: int,
 *     name: string,
 *     parentId: int|null,
 * }
 *
 * @psalm-type InterspaceOccupancy = array{
 *     id: int,
 *     seriesId: int,
 *     resourceIds: list<int>,
 *     start: string,
 *     end: string,
 *     status: string,
 *     isRecurring: bool,
 *     reference: string|null,
 *     title: string|null,
 *     owner: string|null,
 *     isOwner: bool,
 *     canEdit: bool,
 * }
 *
 * @psalm-type InterspaceReservation = array{
 *     id: int,
 *     seriesId: int,
 *     reference: string,
 *     title: string,
 *     description: string|null,
 *     start: string,
 *     end: string,
 *     status: string,
 *     resourceIds: list<int>,
 *     recurrence: array<string, mixed>|null,
 *     occurrences: int,
 *     owner: string,
 *     participants: list<string>,
 *     invitees: list<string>,
 *     guests: list<array{email: string, name: string|null}>,
 *     accessories: list<array{id: int, quantity: int}>,
 *     attributes: InterspaceAttributeValues,
 *     canEdit: bool,
 *     displayNames: array<string, string>,
 *     reminders: array{beforeStart: int|null, beforeEnd: int|null},
 *     checkIn: array{checkedInAt: string|null, checkedOutAt: string|null, releaseAt: string|null, canCheckIn: bool, canCheckOut: bool}|null,
 * }
 *
 * @psalm-type InterspaceQuota = array{
 *     id: int,
 *     unit: string,
 *     amount: int,
 *     period: string,
 *     groupId: string|null,
 *     scheduleId: int|null,
 *     resourceId: int|null,
 * }
 *
 * @psalm-type InterspaceBlackout = array{
 *     id: int,
 *     title: string,
 *     scheduleId: int,
 *     resourceIds: list<int>,
 *     start: string,
 *     end: string,
 *     recurrence: array<string, mixed>|null,
 *     occurrences: int,
 * }
 *
 * @psalm-type InterspaceBlackoutPeriod = array{
 *     blackoutId: int,
 *     title: string,
 *     resourceIds: list<int>,
 *     start: string,
 *     end: string,
 * }
 *
 * @psalm-type InterspaceBlackoutConflict = array{
 *     reservationId: int,
 *     seriesId: int,
 *     title: string,
 *     owner: string,
 *     start: string,
 *     end: string,
 *     resourceIds: list<int>,
 * }
 *
 * @psalm-type InterspaceBlackoutResult = array{
 *     blackout: InterspaceBlackout,
 *     cancelled: list<InterspaceBlackoutConflict>,
 *     kept: list<InterspaceBlackoutConflict>,
 * }
 *
 * @psalm-type InterspaceAccessoryResource = array{
 *     resourceId: int,
 *     minQuantity: int|null,
 *     maxQuantity: int|null,
 * }
 *
 * @psalm-type InterspaceAccessory = array{
 *     id: int,
 *     name: string,
 *     description: string|null,
 *     quantity: int|null,
 *     resources: list<InterspaceAccessoryResource>,
 * }
 *
 * @psalm-type InterspaceSettings = array{
 *     pendingBlocksSlots: bool,
 * }
 *
 * @psalm-type InterspaceNotificationPreferences = array<string, bool>
 *
 * @psalm-type InterspaceCalendarToken = array{
 *     id: int,
 *     scope: string,
 *     resourceId: int|null,
 *     url: string,
 *     createdAt: int,
 * }
 *
 * @psalm-type InterspaceWaitlistEntry = array{
 *     id: int,
 *     resourceId: int,
 *     start: string,
 *     end: string,
 *     createdAt: string,
 * }
 *
 * @psalm-type InterspaceArea = array{
 *     id: int,
 *     parentId: int|null,
 *     name: string,
 *     description: string|null,
 *     sortOrder: int,
 *     canEdit: bool,
 *     canDelete: bool,
 * }
 *
 * @psalm-type InterspaceMe = array{
 *     userId: string,
 *     isAppAdmin: bool,
 *     canManage: bool,
 *     areas: list<int>,
 *     schedules: list<int>,
 *     resources: list<int>,
 * }
 *
 * @psalm-type InterspaceAdminUser = array{
 *     id: string,
 *     displayName: string,
 * }
 *
 * @psalm-type InterspaceAdminGroups = array{
 *     scope: string,
 *     scopeId: int|null,
 *     groups: list<string>,
 *     users: list<InterspaceAdminUser>,
 * }
 *
 * @psalm-api
 */
final class ResponseDefinitions {
}
