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
 * @template-extends BaseMapper<Participant>
 */
final class ParticipantMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::PARTICIPANTS, Participant::class);
	}

	/**
	 * @return list<Participant>
	 * @throws Exception
	 */
	public function findBySeries(int $seriesId): array {
		return $this->findWhereInt('series_id', $seriesId);
	}

	/**
	 * @throws Exception
	 */
	public function deleteBySeries(int $seriesId): int {
		return $this->deleteWhereInt('series_id', $seriesId);
	}

	/**
	 * @throws Exception
	 */
	public function deleteByUser(string $userId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $qb->executeStatement();
	}

	/**
	 * @param list<int> $ids
	 * @return list<Participant>
	 * @throws Exception
	 */
	public function findBySeriesIds(array $ids): array {
		return $this->findWhereIntIn('series_id', $ids, 'id');
	}

	/**
	 * Participations of a Nextcloud user (as participant or invitee).
	 *
	 * @return list<Participant>
	 * @throws Exception
	 */
	public function findByUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('series_id');
		return $this->findEntities($qb);
	}
}
