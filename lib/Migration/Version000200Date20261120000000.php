<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Migration;

use Closure;
use OCA\Interspace\Db\Table;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\Attributes\CreateTable;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Links between Calendar app events that invite an Interspace room and their reservations (#51).
 *
 * @psalm-api
 */
#[CreateTable(table: Table::CALENDAR_LINKS, description: 'Calendar app events that booked an Interspace room')]
final class Version000200Date20261120000000 extends SimpleMigrationStep {
	private const LENGTH_UID = 255;
	private const LENGTH_PRINCIPAL = 64;
	private const LENGTH_ADDRESS = 320;

	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array<array-key, mixed> $options
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable(Table::CALENDAR_LINKS)) {
			return null;
		}
		$table = $schema->createTable(Table::CALENDAR_LINKS);
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('event_uid', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_UID]);
		$table->addColumn('resource_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('series_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('organizer_uid', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_PRINCIPAL]);
		$table->addColumn('organizer_address', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_ADDRESS]);
		$table->addColumn('room_address', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_ADDRESS]);
		$table->addColumn('sequence', Types::INTEGER, ['notnull' => true, 'default' => 0]);
		$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['event_uid', 'resource_id'], 'is_callink_event');
		$table->addIndex(['series_id'], 'is_callink_series');
		$table->addIndex(['organizer_uid'], 'is_callink_organizer');
		return $schema;
	}
}
