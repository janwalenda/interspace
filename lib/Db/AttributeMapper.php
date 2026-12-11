<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCP\DB\Exception;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<Attribute>
 */
final class AttributeMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::ATTRIBUTES, Attribute::class);
	}

	/**
	 * @return list<Attribute> ordered by entity, sort order and label
	 * @throws Exception
	 */
	public function findAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())->orderBy('entity')->addOrderBy('sort_order')->addOrderBy('label')->addOrderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * @return list<Attribute> ordered by sort order and label
	 * @throws Exception
	 */
	public function findByEntity(AttributeEntity $entity): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('entity', $qb->createNamedParameter($entity->value)))
			->orderBy('sort_order')
			->addOrderBy('label')
			->addOrderBy('id');
		return $this->findEntities($qb);
	}
}
