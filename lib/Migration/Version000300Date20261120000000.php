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
 * Blackouts: periods in which resources cannot be booked (#23).
 *
 * @psalm-api
 */
#[CreateTable(table: Table::BLACKOUTS, description: 'Recurring periods in which resources cannot be booked')]
#[CreateTable(table: Table::BLACKOUT_TIMES, description: 'Occurrences of blackouts per resource')]
final class Version000300Date20261120000000 extends SimpleMigrationStep {
	private const LENGTH_NAME = 255;
	private const LENGTH_PRINCIPAL = 64;

	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array<array-key, mixed> $options
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = false;
		if (!$schema->hasTable(Table::BLACKOUTS)) {
			$table = $schema->createTable(Table::BLACKOUTS);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_NAME]);
			$table->addColumn('schedule_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('starts_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('ends_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('recurrence', Types::TEXT, ['notnull' => false]);
			$table->addColumn('created_by', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_PRINCIPAL]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$changed = true;
		}
		if (!$schema->hasTable(Table::BLACKOUT_TIMES)) {
			$table = $schema->createTable(Table::BLACKOUT_TIMES);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('blackout_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('resource_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('starts_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('ends_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['resource_id', 'starts_at', 'ends_at'], 'is_blkt_resource_time');
			$table->addIndex(['blackout_id'], 'is_blkt_blackout');
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
