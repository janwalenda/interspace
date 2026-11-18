<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<BookableResource>
 */
final class BookableResourceMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::RESOURCES, BookableResource::class);
	}

	/**
	 * @return list<BookableResource>
	 * @throws Exception
	 */
	public function findAll(bool $includeHidden = false): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		if (!$includeHidden) {
			$qb->where($qb->expr()->neq('status', $qb->createNamedParameter(ResourceStatus::Hidden->value, IQueryBuilder::PARAM_INT)));
		}
		$qb->orderBy('sort_order')->addOrderBy('name')->addOrderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * @return list<BookableResource>
	 * @throws Exception
	 */
	public function findBySchedule(int $scheduleId): array {
		return $this->findWhereInt('schedule_id', $scheduleId, 'name');
	}

	/**
	 * @throws Exception
	 */
	public function existsWithType(int $typeId): bool {
		return $this->existsWhereInt('type_id', $typeId);
	}

	/**
	 * @throws Exception
	 */
	public function existsInGroup(int $groupId): bool {
		return $this->existsWhereInt('group_id', $groupId);
	}

	/**
	 * @param list<int> $ids
	 * @return list<BookableResource>
	 * @throws Exception
	 */
	public function findByIds(array $ids): array {
		if ($ids === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->in('id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)))
			->orderBy('id');
		return $this->findEntities($qb);
	}
}
