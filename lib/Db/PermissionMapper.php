<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\PrincipalType;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<Permission>
 */
final class PermissionMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::PERMISSIONS, Permission::class);
	}

	/**
	 * @return list<Permission>
	 * @throws Exception
	 */
	public function findByResource(int $resourceId): array {
		return $this->findWhereInt('resource_id', $resourceId);
	}

	/**
	 * Permissions granted to a user directly or through one of their groups.
	 *
	 * @param list<string> $groupIds
	 * @return list<Permission>
	 * @throws Exception
	 */
	public function findForUser(string $userId, array $groupIds, ?int $resourceId = null): array {
		$qb = $this->db->getQueryBuilder();
		$principal = $qb->expr()->andX(
			$qb->expr()->eq('principal_type', $qb->createNamedParameter(PrincipalType::User->value, IQueryBuilder::PARAM_INT)),
			$qb->expr()->eq('principal_id', $qb->createNamedParameter($userId)),
		);
		if ($groupIds !== []) {
			$principal = $qb->expr()->orX($principal, $qb->expr()->andX(
				$qb->expr()->eq('principal_type', $qb->createNamedParameter(PrincipalType::Group->value, IQueryBuilder::PARAM_INT)),
				$qb->expr()->in('principal_id', $qb->createNamedParameter($groupIds, IQueryBuilder::PARAM_STR_ARRAY)),
			));
		}
		$qb->select('*')->from($this->getTableName())->where($principal);
		if ($resourceId !== null) {
			$qb->andWhere($qb->expr()->eq('resource_id', $qb->createNamedParameter($resourceId, IQueryBuilder::PARAM_INT)));
		}
		$qb->orderBy('resource_id')->addOrderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * @throws Exception
	 */
	public function deleteByResource(int $resourceId): int {
		return $this->deleteWhereInt('resource_id', $resourceId);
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
