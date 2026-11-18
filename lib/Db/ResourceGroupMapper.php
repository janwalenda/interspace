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
 * @template-extends BaseMapper<ResourceGroup>
 */
final class ResourceGroupMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::RESOURCE_GROUPS, ResourceGroup::class);
	}

	/**
	 * @return list<ResourceGroup>
	 * @throws Exception
	 */
	public function findAll(): array {
		return $this->findAllOrderedBy('name');
	}

	/**
	 * @return list<ResourceGroup>
	 * @throws Exception
	 */
	public function findChildren(int $parentId): array {
		return $this->findWhereInt('parent_id', $parentId, 'name');
	}
}
