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
use OCP\Migration\Attributes\DropColumn;
use OCP\Migration\Attributes\DropIndex;
use OCP\Migration\Attributes\ModifyColumn;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Removes the group column of administrator assignments, replaced by principal_type and
 * principal_id in the previous migration, and makes principal_id NOT NULL (#57).
 *
 * @psalm-api
 */
#[DropIndex(table: Table::ADMINS, description: 'Replaced by the principal index')]
#[DropColumn(table: Table::ADMINS, name: 'group_id', description: 'Replaced by principal_type and principal_id')]
#[ModifyColumn(table: Table::ADMINS, name: 'principal_id', description: 'NOT NULL once every row has a principal')]
final class Version001001Date20261222000000 extends SimpleMigrationStep {
	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array<array-key, mixed> $options
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$admins = $schema->getTable(Table::ADMINS);
		if ($admins->hasIndex('is_admin_group')) {
			$admins->dropIndex('is_admin_group');
		}
		if ($admins->hasColumn('group_id')) {
			$admins->dropColumn('group_id');
		}
		$principal = $admins->getColumn('principal_id');
		if (!$principal->getNotnull()) {
			$principal->setNotnull(true);
		}
		return $schema;
	}
}
