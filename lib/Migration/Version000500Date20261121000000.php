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
 * Custom attributes of reservations, resources and resource types (#25).
 *
 * @psalm-api
 */
#[CreateTable(table: Table::ATTRIBUTES, description: 'Custom fields of reservations, resources and resource types')]
#[CreateTable(table: Table::ATTRIBUTE_VALUES, description: 'Values of custom fields')]
final class Version000500Date20261121000000 extends SimpleMigrationStep {
	private const LENGTH_LABEL = 255;
	private const LENGTH_PATTERN = 255;

	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array<array-key, mixed> $options
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = false;
		if (!$schema->hasTable(Table::ATTRIBUTES)) {
			$table = $schema->createTable(Table::ATTRIBUTES);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('entity', Types::SMALLINT, ['notnull' => true]);
			$table->addColumn('type', Types::SMALLINT, ['notnull' => true]);
			$table->addColumn('label', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_LABEL]);
			$table->addColumn('required', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$table->addColumn('pattern', Types::STRING, ['notnull' => false, 'length' => self::LENGTH_PATTERN]);
			$table->addColumn('options', Types::TEXT, ['notnull' => false]);
			$table->addColumn('admin_only', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$table->addColumn('sort_order', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['entity'], 'is_attr_entity');
			$changed = true;
		}
		if (!$schema->hasTable(Table::ATTRIBUTE_VALUES)) {
			$table = $schema->createTable(Table::ATTRIBUTE_VALUES);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('attribute_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('entity_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('value', Types::TEXT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['attribute_id', 'entity_id'], 'is_attrv_unique');
			$table->addIndex(['entity_id'], 'is_attrv_entity');
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
