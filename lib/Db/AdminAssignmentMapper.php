<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\AdminScope;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<AdminAssignment>
 */
final class AdminAssignmentMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::ADMINS, AdminAssignment::class);
	}

	/**
	 * @param list<string> $groupIds
	 * @return list<AdminAssignment>
	 * @throws Exception
	 */
	public function findByGroups(array $groupIds): array {
		if ($groupIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->in('group_id', $qb->createNamedParameter($groupIds, IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * @return list<AdminAssignment>
	 * @throws Exception
	 */
	public function findByScope(AdminScope $scope, ?int $scopeId = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('scope', $qb->createNamedParameter($scope->value, IQueryBuilder::PARAM_INT)));
		if ($scopeId === null) {
			$qb->andWhere($qb->expr()->isNull('scope_id'));
		} else {
			$qb->andWhere($qb->expr()->eq('scope_id', $qb->createNamedParameter($scopeId, IQueryBuilder::PARAM_INT)));
		}
		$qb->orderBy('group_id')->addOrderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * @throws Exception
	 */
	public function deleteByGroup(string $groupId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('group_id', $qb->createNamedParameter($groupId)));
		return $qb->executeStatement();
	}
}
