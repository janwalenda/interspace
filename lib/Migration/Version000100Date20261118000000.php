<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Migration;

use Closure;
use Doctrine\DBAL\Schema\Table;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\Attributes\CreateTable;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Core schema for the MVP: schedules, resources, permissions and reservations.
 *
 * All points in time are stored as UTC Unix timestamps (BIGINT seconds); durations are minutes.
 * Index names carry the `is_` prefix because PostgreSQL requires them to be unique per schema.
 *
 * @psalm-api
 */
#[CreateTable(table: self::TABLE_SCHEDULES, description: 'Schedules with time zone and slot layout')]
#[CreateTable(table: self::TABLE_SLOTS, description: 'Time slots of a schedule, optionally per weekday')]
#[CreateTable(table: self::TABLE_RESOURCE_TYPES, description: 'Types of bookable resources')]
#[CreateTable(table: self::TABLE_RESOURCE_GROUPS, description: 'Hierarchical groups of resources')]
#[CreateTable(table: self::TABLE_RESOURCES, description: 'Bookable resources with booking rules')]
#[CreateTable(table: self::TABLE_PERMISSIONS, description: 'Booking permissions per resource for Nextcloud users and groups')]
#[CreateTable(table: self::TABLE_ADMINS, description: 'Nextcloud groups administering the app, schedules or resources')]
#[CreateTable(table: self::TABLE_SERIES, description: 'Reservation series with owner, status and recurrence')]
#[CreateTable(table: self::TABLE_RESERVATIONS, description: 'Concrete reservation instances of a series')]
#[CreateTable(table: self::TABLE_SERIES_RESOURCES, description: 'Resources booked by a reservation series')]
#[CreateTable(table: self::TABLE_PARTICIPANTS, description: 'Participants, invitees and guests of a reservation series')]
#[CreateTable(table: self::TABLE_CALENDAR_TOKENS, description: 'Tokens for iCalendar subscription feeds')]
final class Version000100Date20261118000000 extends SimpleMigrationStep {
	public const TABLE_SCHEDULES = 'interspace_schedules';
	public const TABLE_SLOTS = 'interspace_slots';
	public const TABLE_RESOURCE_TYPES = 'interspace_res_types';
	public const TABLE_RESOURCE_GROUPS = 'interspace_res_groups';
	public const TABLE_RESOURCES = 'interspace_resources';
	public const TABLE_PERMISSIONS = 'interspace_permissions';
	public const TABLE_ADMINS = 'interspace_admins';
	public const TABLE_SERIES = 'interspace_series';
	public const TABLE_RESERVATIONS = 'interspace_reservations';
	public const TABLE_SERIES_RESOURCES = 'interspace_series_resources';
	public const TABLE_PARTICIPANTS = 'interspace_participants';
	public const TABLE_CALENDAR_TOKENS = 'interspace_cal_tokens';

	private const LENGTH_NAME = 255;
	private const LENGTH_PRINCIPAL = 64;
	private const LENGTH_TIMEZONE = 64;
	private const LENGTH_REFERENCE = 32;
	private const LENGTH_TOKEN = 64;
	private const LENGTH_COLOR = 7;
	private const DEFAULT_DAYS_VISIBLE = 7;

	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array<array-key, mixed> $options
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ISchemaWrapper {
		$schema = $schemaClosure();

		$this->createSchedules($schema);
		$this->createSlots($schema);
		$this->createResourceTypes($schema);
		$this->createResourceGroups($schema);
		$this->createResources($schema);
		$this->createPermissions($schema);
		$this->createAdmins($schema);
		$this->createSeries($schema);
		$this->createReservations($schema);
		$this->createSeriesResources($schema);
		$this->createParticipants($schema);
		$this->createCalendarTokens($schema);

		return $schema;
	}

	private function createSchedules(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::TABLE_SCHEDULES)) {
			return;
		}
		$table = $schema->createTable(self::TABLE_SCHEDULES);
		$this->addId($table);
		$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_NAME]);
		$table->addColumn('description', Types::TEXT, ['notnull' => false]);
		$table->addColumn('timezone', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_TIMEZONE]);
		$table->addColumn('week_start', Types::SMALLINT, ['notnull' => true, 'default' => IsoWeekday::Monday->value]);
		$table->addColumn('days_visible', Types::SMALLINT, ['notnull' => true, 'default' => self::DEFAULT_DAYS_VISIBLE]);
		$this->addTimestamps($table);
		$table->setPrimaryKey(['id']);
	}

	private function createSlots(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::TABLE_SLOTS)) {
			return;
		}
		$table = $schema->createTable(self::TABLE_SLOTS);
		$this->addId($table);
		$table->addColumn('schedule_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		// ISO-8601 weekday (1 = Monday … 7 = Sunday); NULL applies the slot to every day.
		$table->addColumn('weekday', Types::SMALLINT, ['notnull' => false]);
		$table->addColumn('start_minute', Types::SMALLINT, ['notnull' => true]);
		$table->addColumn('end_minute', Types::SMALLINT, ['notnull' => true]);
		$table->addColumn('bookable', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
		$table->addColumn('label', Types::STRING, ['notnull' => false, 'length' => self::LENGTH_NAME]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['schedule_id', 'weekday'], 'is_slot_schedule');
	}

	private function createResourceTypes(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::TABLE_RESOURCE_TYPES)) {
			return;
		}
		$table = $schema->createTable(self::TABLE_RESOURCE_TYPES);
		$this->addId($table);
		$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_NAME]);
		$table->addColumn('description', Types::TEXT, ['notnull' => false]);
		$table->setPrimaryKey(['id']);
	}

	private function createResourceGroups(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::TABLE_RESOURCE_GROUPS)) {
			return;
		}
		$table = $schema->createTable(self::TABLE_RESOURCE_GROUPS);
		$this->addId($table);
		$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_NAME]);
		$table->addColumn('parent_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['parent_id'], 'is_rgroup_parent');
	}

	private function createResources(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::TABLE_RESOURCES)) {
			return;
		}
		$table = $schema->createTable(self::TABLE_RESOURCES);
		$this->addId($table);
		$table->addColumn('schedule_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('type_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('group_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_NAME]);
		$table->addColumn('description', Types::TEXT, ['notnull' => false]);
		$table->addColumn('location', Types::STRING, ['notnull' => false, 'length' => self::LENGTH_NAME]);
		$table->addColumn('status', Types::SMALLINT, ['notnull' => true, 'default' => ResourceStatus::Available->value]);
		$table->addColumn('status_reason', Types::STRING, ['notnull' => false, 'length' => self::LENGTH_NAME]);
		// Booking rules; NULL means "no restriction". Durations and notice periods in minutes.
		$table->addColumn('min_duration', Types::INTEGER, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('max_duration', Types::INTEGER, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('min_notice', Types::INTEGER, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('max_notice', Types::INTEGER, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('buffer_time', Types::INTEGER, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('max_participants', Types::INTEGER, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('allow_multi_day', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
		$table->addColumn('requires_approval', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
		$table->addColumn('color', Types::STRING, ['notnull' => false, 'length' => self::LENGTH_COLOR]);
		$table->addColumn('sort_order', Types::INTEGER, ['notnull' => false]);
		$this->addTimestamps($table);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['schedule_id'], 'is_res_schedule');
		$table->addIndex(['type_id'], 'is_res_type');
		$table->addIndex(['group_id'], 'is_res_group');
	}

	private function createPermissions(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::TABLE_PERMISSIONS)) {
			return;
		}
		$table = $schema->createTable(self::TABLE_PERMISSIONS);
		$this->addId($table);
		$table->addColumn('resource_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('principal_type', Types::SMALLINT, ['notnull' => true]);
		$table->addColumn('principal_id', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_PRINCIPAL]);
		$table->addColumn('level', Types::SMALLINT, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['resource_id', 'principal_type', 'principal_id'], 'is_perm_unique');
		$table->addIndex(['principal_type', 'principal_id'], 'is_perm_principal');
	}

	private function createAdmins(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::TABLE_ADMINS)) {
			return;
		}
		$table = $schema->createTable(self::TABLE_ADMINS);
		$this->addId($table);
		$table->addColumn('scope', Types::SMALLINT, ['notnull' => true]);
		// NULL for the app-wide scope, otherwise the schedule or resource id.
		$table->addColumn('scope_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('group_id', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_PRINCIPAL]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['scope', 'scope_id'], 'is_admin_scope');
		$table->addIndex(['group_id'], 'is_admin_group');
	}

	private function createSeries(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::TABLE_SERIES)) {
			return;
		}
		$table = $schema->createTable(self::TABLE_SERIES);
		$this->addId($table);
		$table->addColumn('reference', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_REFERENCE]);
		$table->addColumn('owner_uid', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_PRINCIPAL]);
		$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_NAME]);
		$table->addColumn('description', Types::TEXT, ['notnull' => false]);
		$table->addColumn('status', Types::SMALLINT, ['notnull' => true]);
		// Serialized recurrence rule (JSON); NULL for single reservations.
		$table->addColumn('recurrence', Types::TEXT, ['notnull' => false]);
		$this->addTimestamps($table);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['reference'], 'is_series_reference');
		$table->addIndex(['owner_uid'], 'is_series_owner');
		$table->addIndex(['status'], 'is_series_status');
	}

	private function createReservations(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::TABLE_RESERVATIONS)) {
			return;
		}
		$table = $schema->createTable(self::TABLE_RESERVATIONS);
		$this->addId($table);
		$table->addColumn('series_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('starts_at', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('ends_at', Types::BIGINT, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['series_id'], 'is_resv_series');
		$table->addIndex(['starts_at', 'ends_at'], 'is_resv_time');
	}

	private function createSeriesResources(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::TABLE_SERIES_RESOURCES)) {
			return;
		}
		$table = $schema->createTable(self::TABLE_SERIES_RESOURCES);
		$this->addId($table);
		$table->addColumn('series_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('resource_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['series_id', 'resource_id'], 'is_sres_unique');
		$table->addIndex(['resource_id'], 'is_sres_resource');
	}

	private function createParticipants(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::TABLE_PARTICIPANTS)) {
			return;
		}
		$table = $schema->createTable(self::TABLE_PARTICIPANTS);
		$this->addId($table);
		$table->addColumn('series_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('role', Types::SMALLINT, ['notnull' => true]);
		// Either a Nextcloud user id or, for guests, an email address.
		$table->addColumn('user_id', Types::STRING, ['notnull' => false, 'length' => self::LENGTH_PRINCIPAL]);
		$table->addColumn('email', Types::STRING, ['notnull' => false, 'length' => self::LENGTH_NAME]);
		$table->addColumn('display_name', Types::STRING, ['notnull' => false, 'length' => self::LENGTH_NAME]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['series_id'], 'is_part_series');
		$table->addIndex(['user_id'], 'is_part_user');
	}

	private function createCalendarTokens(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::TABLE_CALENDAR_TOKENS)) {
			return;
		}
		$table = $schema->createTable(self::TABLE_CALENDAR_TOKENS);
		$this->addId($table);
		$table->addColumn('token', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_TOKEN]);
		$table->addColumn('owner_uid', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_PRINCIPAL]);
		$table->addColumn('scope', Types::SMALLINT, ['notnull' => true]);
		$table->addColumn('scope_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['token'], 'is_caltok_token');
		$table->addIndex(['owner_uid'], 'is_caltok_owner');
	}

	private function addId(Table $table): void {
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
	}

	private function addTimestamps(Table $table): void {
		$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
	}
}
