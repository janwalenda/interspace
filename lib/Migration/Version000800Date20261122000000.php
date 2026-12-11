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
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Check-in, check-out and automatic release (#27).
 *
 * @psalm-api
 */
#[AddColumn(table: Table::RESOURCES, name: 'requires_check_in', type: ColumnType::BOOLEAN, description: 'Whether people have to check in')]
#[AddColumn(table: Table::RESOURCES, name: 'auto_release_after', type: ColumnType::INTEGER, description: 'Minutes after the start to release reservations without check-in')]
#[AddColumn(table: Table::RESERVATIONS, name: 'checked_in_at', type: ColumnType::BIGINT, description: 'When somebody checked in')]
#[AddColumn(table: Table::RESERVATIONS, name: 'checked_out_at', type: ColumnType::BIGINT, description: 'When somebody checked out')]
final class Version000800Date20261122000000 extends SimpleMigrationStep {
	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array<array-key, mixed> $options
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$resources = $schema->getTable(Table::RESOURCES);
		if (!$resources->hasColumn('requires_check_in')) {
			$resources->addColumn('requires_check_in', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
		}
		if (!$resources->hasColumn('auto_release_after')) {
			$resources->addColumn('auto_release_after', Types::INTEGER, ['notnull' => false, 'unsigned' => true]);
		}
		$reservations = $schema->getTable(Table::RESERVATIONS);
		foreach (['checked_in_at', 'checked_out_at'] as $column) {
			if (!$reservations->hasColumn($column)) {
				$reservations->addColumn($column, Types::BIGINT, ['notnull' => false]);
			}
		}
		return $schema;
	}
}
