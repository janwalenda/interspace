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
 * Accessories: countable add-ons booked together with resources (#22).
 *
 * @psalm-api
 */
#[CreateTable(table: Table::ACCESSORIES, description: 'Countable add-ons such as projectors')]
#[CreateTable(table: Table::RESOURCE_ACCESSORIES, description: 'Resources an accessory is bound to, with quantity limits')]
#[CreateTable(table: Table::SERIES_ACCESSORIES, description: 'Accessories booked by reservation series')]
final class Version000400Date20261121000000 extends SimpleMigrationStep {
	private const LENGTH_NAME = 255;

	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array<array-key, mixed> $options
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = false;
		if (!$schema->hasTable(Table::ACCESSORIES)) {
			$table = $schema->createTable(Table::ACCESSORIES);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_NAME]);
			$table->addColumn('description', Types::TEXT, ['notnull' => false]);
			$table->addColumn('quantity', Types::INTEGER, ['notnull' => false, 'unsigned' => true]);
			$table->setPrimaryKey(['id']);
			$changed = true;
		}
		if (!$schema->hasTable(Table::RESOURCE_ACCESSORIES)) {
			$table = $schema->createTable(Table::RESOURCE_ACCESSORIES);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('accessory_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('resource_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('min_quantity', Types::INTEGER, ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('max_quantity', Types::INTEGER, ['notnull' => false, 'unsigned' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['accessory_id', 'resource_id'], 'is_resacc_unique');
			$table->addIndex(['resource_id'], 'is_resacc_resource');
			$changed = true;
		}
		if (!$schema->hasTable(Table::SERIES_ACCESSORIES)) {
			$table = $schema->createTable(Table::SERIES_ACCESSORIES);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('series_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('accessory_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('quantity', Types::INTEGER, ['notnull' => true, 'unsigned' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['series_id', 'accessory_id'], 'is_seracc_unique');
			$table->addIndex(['accessory_id'], 'is_seracc_accessory');
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
