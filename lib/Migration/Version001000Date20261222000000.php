<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Migration;

use Closure;
use OCA\Interspace\Db\Table;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\Attributes\AddColumn;
use OCP\Migration\Attributes\AddIndex;
use OCP\Migration\Attributes\ColumnType;
use OCP\Migration\Attributes\CreateTable;
use OCP\Migration\Attributes\IndexType;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Delegated administration (#57): areas, schedules in areas, and users as administrators.
 *
 * Existing administrator assignments become group assignments. The next migration removes the old
 * group column and makes principal_id NOT NULL, after the data has been copied.
 *
 * @psalm-api
 */
#[CreateTable(table: Table::AREAS, description: 'Tree of areas whose administrators manage the schedules in them')]
#[AddColumn(table: Table::SCHEDULES, name: 'area_id', type: ColumnType::BIGINT, description: 'Area the schedule belongs to, NULL for none')]
#[AddIndex(table: Table::SCHEDULES, type: IndexType::INDEX, description: 'Schedules of an area')]
#[AddColumn(table: Table::ADMINS, name: 'principal_type', type: ColumnType::SMALLINT, description: 'Whether a user or a group is administrator')]
#[AddColumn(table: Table::ADMINS, name: 'principal_id', type: ColumnType::STRING, description: 'User or group id of the administrator')]
#[AddIndex(table: Table::ADMINS, type: IndexType::INDEX, description: 'Assignments of a user or group')]
final class Version001000Date20261222000000 extends SimpleMigrationStep {
	private const LENGTH_NAME = 255;
	private const LENGTH_PRINCIPAL = 64;

	/**
	 * @psalm-api instantiated by the Nextcloud migration service
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}

	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array<array-key, mixed> $options
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if (!$schema->hasTable(Table::AREAS)) {
			$table = $schema->createTable(Table::AREAS);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('parent_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => self::LENGTH_NAME]);
			$table->addColumn('description', Types::TEXT, ['notnull' => false]);
			$table->addColumn('sort_order', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['parent_id'], 'is_area_parent');
		}

		$schedules = $schema->getTable(Table::SCHEDULES);
		if (!$schedules->hasColumn('area_id')) {
			$schedules->addColumn('area_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$schedules->addIndex(['area_id'], 'is_schedule_area');
		}

		$admins = $schema->getTable(Table::ADMINS);
		if (!$admins->hasColumn('principal_type')) {
			$admins->addColumn('principal_type', Types::SMALLINT, ['notnull' => true, 'default' => PrincipalType::Group->value]);
			// Nullable until the data is copied; the next migration makes it NOT NULL.
			$admins->addColumn('principal_id', Types::STRING, ['notnull' => false, 'length' => self::LENGTH_PRINCIPAL]);
			$admins->addIndex(['principal_type', 'principal_id'], 'is_admin_principal');
		}
		return $schema;
	}

	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array<array-key, mixed> $options
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		if (!$schemaClosure()->getTable(Table::ADMINS)->hasColumn('group_id')) {
			return;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->update(Table::ADMINS)
			->set('principal_type', $qb->createNamedParameter(PrincipalType::Group->value))
			->set('principal_id', 'group_id')
			->where($qb->expr()->isNull('principal_id'));
		$qb->executeStatement();
	}
}
