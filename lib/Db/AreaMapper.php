<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCP\DB\Exception;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<Area>
 */
final class AreaMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::AREAS, Area::class);
	}

	/**
	 * @return list<Area> ordered by sort order and name
	 * @throws Exception
	 */
	public function findAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->orderBy('sort_order')
			->addOrderBy('name')
			->addOrderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * @throws Exception
	 */
	public function hasChildren(int $id): bool {
		return $this->existsWhereInt('parent_id', $id);
	}
}
