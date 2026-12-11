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
 * Waitlist for booked times (#28).
 *
 * @psalm-api
 */
#[CreateTable(table: Table::WAITLIST, description: 'People waiting for a booked time of a resource to become free')]
final class Version000900Date20261211000000 extends SimpleMigrationStep {
	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array<array-key, mixed> $options
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if (!$schema->hasTable(Table::WAITLIST)) {
			$table = $schema->createTable(Table::WAITLIST);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('resource_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('starts_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('ends_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['user_id', 'resource_id', 'starts_at', 'ends_at'], 'is_waitlist_unique');
			$table->addIndex(['resource_id', 'starts_at'], 'is_waitlist_resource');
			$table->addIndex(['starts_at'], 'is_waitlist_start');
		}
		return $schema;
	}
}
