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
use OCP\Migration\Attributes\AddColumn;
use OCP\Migration\Attributes\ColumnType;
use OCP\Migration\Attributes\CreateTable;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Reminders before the start and end of reservations (#26).
 *
 * @psalm-api
 */
#[AddColumn(table: Table::SERIES, name: 'reminder_start', type: ColumnType::INTEGER, description: 'Minutes before the start to remind')]
#[AddColumn(table: Table::SERIES, name: 'reminder_end', type: ColumnType::INTEGER, description: 'Minutes before the end to remind')]
#[CreateTable(table: Table::REMINDERS_SENT, description: 'Reminders already sent, so none is sent twice')]
final class Version000700Date20261122000000 extends SimpleMigrationStep {
	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array<array-key, mixed> $options
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$series = $schema->getTable(Table::SERIES);
		foreach (['reminder_start', 'reminder_end'] as $column) {
			if (!$series->hasColumn($column)) {
				$series->addColumn($column, Types::INTEGER, ['notnull' => false, 'unsigned' => true]);
			}
		}
		if (!$schema->hasTable(Table::REMINDERS_SENT)) {
			$table = $schema->createTable(Table::REMINDERS_SENT);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('reservation_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('kind', Types::SMALLINT, ['notnull' => true]);
			$table->addColumn('due_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('sent_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['reservation_id', 'kind', 'due_at'], 'is_remsent_unique');
		}
		return $schema;
	}
}
