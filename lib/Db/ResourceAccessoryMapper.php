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
 * @template-extends BaseMapper<ResourceAccessory>
 */
final class ResourceAccessoryMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::RESOURCE_ACCESSORIES, ResourceAccessory::class);
	}

	/**
	 * @return list<ResourceAccessory> ordered by accessory, then resource
	 * @throws Exception
	 */
	public function findAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())->orderBy('accessory_id')->addOrderBy('resource_id');
		return $this->findEntities($qb);
	}

	/**
	 * @param list<int> $accessoryIds
	 * @return list<ResourceAccessory> ordered by resource
	 * @throws Exception
	 */
	public function findByAccessories(array $accessoryIds): array {
		return $this->findWhereIntIn('accessory_id', $accessoryIds, 'resource_id');
	}

	/**
	 * @param list<int> $resourceIds
	 * @return list<ResourceAccessory> ordered by accessory
	 * @throws Exception
	 */
	public function findByResources(array $resourceIds): array {
		return $this->findWhereIntIn('resource_id', $resourceIds, 'accessory_id');
	}

	/**
	 * @throws Exception
	 */
	public function deleteByAccessory(int $accessoryId): void {
		$this->deleteWhereInt('accessory_id', $accessoryId);
	}

	/**
	 * @throws Exception
	 */
	public function deleteByResource(int $resourceId): void {
		$this->deleteWhereInt('resource_id', $resourceId);
	}
}
