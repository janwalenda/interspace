<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Migration;

use OCA\Interspace\Db\Table;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Migration\Version000100Date20261118000000 as CoreSchema;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CoreSchema::class)]
final class CoreSchemaTest extends TestCase {
	private const NOW = 1_795_000_000;

	private IDBConnection $db;

	#[\Override]
	protected function setUp(): void {
		$this->db = Server::get(IDBConnection::class);
		$this->db->beginTransaction();
	}

	#[\Override]
	protected function tearDown(): void {
		$this->db->rollBack();
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function tableProvider(): iterable {
		foreach ([
			Table::SCHEDULES,
			Table::SLOTS,
			Table::RESOURCE_TYPES,
			Table::RESOURCE_GROUPS,
			Table::RESOURCES,
			Table::PERMISSIONS,
			Table::ADMINS,
			Table::SERIES,
			Table::RESERVATIONS,
			Table::SERIES_RESOURCES,
			Table::PARTICIPANTS,
			Table::CALENDAR_TOKENS,
			Table::CALENDAR_LINKS,
			Table::BLACKOUTS,
			Table::BLACKOUT_TIMES,
			Table::ACCESSORIES,
			Table::RESOURCE_ACCESSORIES,
			Table::SERIES_ACCESSORIES,
			Table::ATTRIBUTES,
			Table::ATTRIBUTE_VALUES,
			Table::QUOTAS,
			Table::REMINDERS_SENT,
			Table::WAITLIST,
			Table::AREAS,
		] as $table) {
			yield $table => [$table];
		}
	}

	#[DataProvider('tableProvider')]
	public function testTableExists(string $table): void {
		self::assertTrue($this->db->tableExists($table), "Table {$table} is missing");
	}

	public function testResourceDefaultsToAvailableWithoutRestrictions(): void {
		$scheduleId = $this->insertSchedule();
		$qb = $this->db->getQueryBuilder();
		$qb->insert(Table::RESOURCES)
			->values([
				'schedule_id' => $qb->createNamedParameter($scheduleId, IQueryBuilder::PARAM_INT),
				'name' => $qb->createNamedParameter('Room A'),
				'created_at' => $qb->createNamedParameter(self::NOW, IQueryBuilder::PARAM_INT),
				'updated_at' => $qb->createNamedParameter(self::NOW, IQueryBuilder::PARAM_INT),
			])
			->executeStatement();
		$resourceId = $qb->getLastInsertId();

		$select = $this->db->getQueryBuilder();
		$row = $select->select('status', 'requires_approval', 'allow_multi_day', 'max_duration')
			->from(Table::RESOURCES)
			->where($select->expr()->eq('id', $select->createNamedParameter($resourceId, IQueryBuilder::PARAM_INT)))
			->executeQuery()
			->fetch();

		self::assertIsArray($row);
		self::assertSame(ResourceStatus::Available->value, (int)$row['status']);
		self::assertFalse((bool)$row['requires_approval']);
		self::assertFalse((bool)$row['allow_multi_day']);
		self::assertNull($row['max_duration']);
	}

	public function testPermissionIsUniquePerResourceAndPrincipal(): void {
		$this->insertPermission();

		try {
			$this->insertPermission();
			self::fail('Duplicate permission was accepted');
		} catch (DbException $e) {
			self::assertSame(DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION, $e->getReason());
		}
	}

	public function testSeriesReferenceIsUnique(): void {
		$this->insertSeries('REF-1');

		try {
			$this->insertSeries('REF-1');
			self::fail('Duplicate series reference was accepted');
		} catch (DbException $e) {
			self::assertSame(DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION, $e->getReason());
		}
	}

	private function insertSchedule(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(Table::SCHEDULES)
			->values([
				'name' => $qb->createNamedParameter('Main building'),
				'timezone' => $qb->createNamedParameter('Europe/Berlin'),
				'created_at' => $qb->createNamedParameter(self::NOW, IQueryBuilder::PARAM_INT),
				'updated_at' => $qb->createNamedParameter(self::NOW, IQueryBuilder::PARAM_INT),
			])
			->executeStatement();
		return $qb->getLastInsertId();
	}

	private function insertPermission(): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(Table::PERMISSIONS)
			->values([
				'resource_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'principal_type' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'principal_id' => $qb->createNamedParameter('alice'),
				'level' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
			])
			->executeStatement();
	}

	private function insertSeries(string $reference): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(Table::SERIES)
			->values([
				'reference' => $qb->createNamedParameter($reference),
				'owner_uid' => $qb->createNamedParameter('alice'),
				'title' => $qb->createNamedParameter('Weekly sync'),
				'status' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'created_at' => $qb->createNamedParameter(self::NOW, IQueryBuilder::PARAM_INT),
				'updated_at' => $qb->createNamedParameter(self::NOW, IQueryBuilder::PARAM_INT),
			])
			->executeStatement();
	}
}
