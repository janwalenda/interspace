<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

/**
 * Database table names (without the instance prefix).
 */
final class Table {
	public const SCHEDULES = 'interspace_schedules';
	public const SLOTS = 'interspace_slots';
	public const RESOURCE_TYPES = 'interspace_res_types';
	public const RESOURCE_GROUPS = 'interspace_res_groups';
	public const RESOURCES = 'interspace_resources';
	public const PERMISSIONS = 'interspace_permissions';
	public const ADMINS = 'interspace_admins';
	public const SERIES = 'interspace_series';
	public const RESERVATIONS = 'interspace_reservations';
	public const SERIES_RESOURCES = 'interspace_series_resources';
	public const PARTICIPANTS = 'interspace_participants';
	public const CALENDAR_TOKENS = 'interspace_cal_tokens';
	public const CALENDAR_LINKS = 'interspace_cal_links';
	public const BLACKOUTS = 'interspace_blackouts';
	public const BLACKOUT_TIMES = 'interspace_blackout_times';
	public const ACCESSORIES = 'interspace_accessories';
	public const RESOURCE_ACCESSORIES = 'interspace_res_accessories';
	public const SERIES_ACCESSORIES = 'interspace_ser_accessories';
	public const ATTRIBUTES = 'interspace_attributes';
	public const ATTRIBUTE_VALUES = 'interspace_attr_values';
	public const QUOTAS = 'interspace_quotas';
	public const REMINDERS_SENT = 'interspace_reminders_sent';
	public const WAITLIST = 'interspace_waitlist';
	public const AREAS = 'interspace_areas';
}
