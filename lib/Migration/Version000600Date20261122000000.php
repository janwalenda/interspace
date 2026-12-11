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
 * Quotas: limits of booked hours or reservations per period (#24).
 *
 * @psalm-api
 */
#[CreateTable(table: Table::QUOTAS, description: 'Limits of booked hours or reservations per day, week, month or year')]
final class Version000600Date20261122000000 extends SimpleMigrationStep {
	private const LENGTH_PRINCIPAL = 64;

	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array<array-key, mixed> $options
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable(Table::QUOTAS)) {
			return null;
		}
		$table = $schema->createTable(Table::QUOTAS);
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('unit', Types::SMALLINT, ['notnull' => true]);
		$table->addColumn('amount', Types::INTEGER, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('period', Types::SMALLINT, ['notnull' => true]);
		$table->addColumn('group_id', Types::STRING, ['notnull' => false, 'length' => self::LENGTH_PRINCIPAL]);
		$table->addColumn('schedule_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('resource_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['group_id'], 'is_quota_group');
		return $schema;
	}
}
