<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Values are stored per attribute and entity ID; the attribute knows which kind of entity it describes.
 *
 * @template-extends BaseMapper<AttributeValue>
 */
final class AttributeValueMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::ATTRIBUTE_VALUES, AttributeValue::class);
	}

	/**
	 * @param list<int> $attributeIds attributes of one kind of entity
	 * @param list<int> $entityIds
	 * @return list<AttributeValue>
	 * @throws Exception
	 */
	public function findFor(array $attributeIds, array $entityIds): array {
		if ($attributeIds === [] || $entityIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->in('attribute_id', $qb->createNamedParameter($attributeIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->in('entity_id', $qb->createNamedParameter($entityIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->orderBy('entity_id')
			->addOrderBy('attribute_id');
		return $this->findEntities($qb);
	}

	/**
	 * @param list<int> $attributeIds attributes of one kind of entity
	 * @throws Exception
	 */
	public function deleteFor(array $attributeIds, int $entityId): void {
		if ($attributeIds === []) {
			return;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->in('attribute_id', $qb->createNamedParameter($attributeIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->eq('entity_id', $qb->createNamedParameter($entityId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	/**
	 * @throws Exception
	 */
	public function deleteByAttribute(int $attributeId): void {
		$this->deleteWhereInt('attribute_id', $attributeId);
	}
}
