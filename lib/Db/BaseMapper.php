<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Common queries for tables with an integer primary key `id`.
 *
 * @template T of Entity
 * @template-extends QBMapper<T>
 */
abstract class BaseMapper extends QBMapper {
	/**
	 * @return T
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 * @throws Exception
	 */
	public function findById(int $id): Entity {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * Delete all rows whose integer column equals the given value.
	 *
	 * @return int number of deleted rows
	 * @throws Exception
	 */
	protected function deleteWhereInt(string $column, int $value): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq($column, $qb->createNamedParameter($value, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}

	/**
	 * @throws Exception
	 */
	protected function existsWhereInt(string $column, int $value): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq($column, $qb->createNamedParameter($value, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		try {
			return $result->fetch() !== false;
		} finally {
			$result->closeCursor();
		}
	}

	/**
	 * @return list<T>
	 * @throws Exception
	 */
	protected function findWhereInt(string $column, int $value, string $orderBy = 'id'): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq($column, $qb->createNamedParameter($value, IQueryBuilder::PARAM_INT)))
			->orderBy($orderBy)
			->addOrderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * @param list<int> $values
	 * @return list<T>
	 * @throws Exception
	 */
	protected function findWhereIntIn(string $column, array $values, string $orderBy = 'id'): array {
		if ($values === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->in($column, $qb->createNamedParameter($values, IQueryBuilder::PARAM_INT_ARRAY)))
			->orderBy($orderBy)
			->addOrderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * @return list<T>
	 * @throws Exception
	 */
	protected function findAllOrderedBy(string $orderBy): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->orderBy($orderBy)
			->addOrderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * @param array<array-key, mixed> $row
	 */
	protected static function intColumn(array $row, string $column): int {
		// Drivers return integers as int or numeric string depending on platform and settings.
		$value = filter_var($row[$column] ?? null, FILTER_VALIDATE_INT);
		if ($value === false) {
			throw new \UnexpectedValueException("Column {$column} is not an integer");
		}
		return $value;
	}
}
