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
 * @template-extends BaseMapper<Accessory>
 */
final class AccessoryMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::ACCESSORIES, Accessory::class);
	}

	/**
	 * @return list<Accessory> ordered by name
	 * @throws Exception
	 */
	public function findAll(): array {
		return $this->findAllOrderedBy('name');
	}

	/**
	 * @param list<int> $ids
	 * @return list<Accessory> ordered by name
	 * @throws Exception
	 */
	public function findByIds(array $ids): array {
		return $this->findWhereIntIn('id', $ids, 'name');
	}
}
