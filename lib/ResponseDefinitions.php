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
 * @psalm-type InterspaceError = array{message: string, errors?: list<array{field: string, code: string, message: string}>}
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
 * @psalm-type InterspaceMe = array{
 *     userId: string,
 *     isAppAdmin: bool,
 * }
 *
 * @psalm-type InterspaceAdminGroups = array{
 *     scope: string,
 *     scopeId: int|null,
 *     groups: list<string>,
 * }
 *
 * @psalm-api
 */
final class ResponseDefinitions {
}
