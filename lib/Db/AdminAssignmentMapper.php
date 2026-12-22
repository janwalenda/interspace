<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\PrincipalType;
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
	 * Assignments of a user, directly or through one of the groups.
	 *
	 * @param list<string> $groupIds
	 * @return list<AdminAssignment>
	 * @throws Exception
	 */
	public function findForUser(string $userId, array $groupIds): array {
		$qb = $this->db->getQueryBuilder();
		$isUser = $qb->expr()->andX(
			$qb->expr()->eq('principal_type', $qb->createNamedParameter(PrincipalType::User->value, IQueryBuilder::PARAM_INT)),
			$qb->expr()->eq('principal_id', $qb->createNamedParameter($userId)),
		);
		$qb->select('*')->from($this->getTableName());
		if ($groupIds === []) {
			$qb->where($isUser);
		} else {
			$qb->where($qb->expr()->orX($isUser, $qb->expr()->andX(
				$qb->expr()->eq('principal_type', $qb->createNamedParameter(PrincipalType::Group->value, IQueryBuilder::PARAM_INT)),
				$qb->expr()->in('principal_id', $qb->createNamedParameter($groupIds, IQueryBuilder::PARAM_STR_ARRAY)),
			)));
		}
		$qb->orderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * @return list<AdminAssignment> groups first, then users, each ordered by id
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
		$qb->orderBy('principal_type', 'DESC')->addOrderBy('principal_id')->addOrderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * @throws Exception
	 */
	public function deleteByScope(AdminScope $scope, int $scopeId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('scope', $qb->createNamedParameter($scope->value, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('scope_id', $qb->createNamedParameter($scopeId, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}

	/**
	 * @throws Exception
	 */
	public function deleteByPrincipal(PrincipalType $type, string $principalId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('principal_type', $qb->createNamedParameter($type->value, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('principal_id', $qb->createNamedParameter($principalId)));
		return $qb->executeStatement();
	}
}
