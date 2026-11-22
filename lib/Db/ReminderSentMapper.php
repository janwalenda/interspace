<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Reminder\DueReminder;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Records sent reminders. Claiming a reminder before sending it makes sending idempotent; the
 * unique index also covers two background jobs running at the same time.
 */
final class ReminderSentMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}

	/**
	 * @return bool true if this call claimed the reminder, false if it was claimed before
	 * @throws Exception
	 */
	public function claim(DueReminder $reminder, int $now): bool {
		if ($this->wasSent($reminder)) {
			return false;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->insert(Table::REMINDERS_SENT)->values([
			'reservation_id' => $qb->createNamedParameter($reminder->reservationId, IQueryBuilder::PARAM_INT),
			'kind' => $qb->createNamedParameter($reminder->kind->value, IQueryBuilder::PARAM_INT),
			'due_at' => $qb->createNamedParameter($reminder->dueAt, IQueryBuilder::PARAM_INT),
			'sent_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT),
		]);
		try {
			$qb->executeStatement();
			return true;
		} catch (Exception $e) {
			if ($e->getReason() === Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				return false;
			}
			throw $e;
		}
	}

	/**
	 * @throws Exception
	 */
	private function wasSent(DueReminder $reminder): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from(Table::REMINDERS_SENT)
			->where($qb->expr()->eq('reservation_id', $qb->createNamedParameter($reminder->reservationId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter($reminder->kind->value, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('due_at', $qb->createNamedParameter($reminder->dueAt, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		try {
			return $result->fetch() !== false;
		} finally {
			$result->closeCursor();
		}
	}

	/**
	 * Forget reminders sent before a time; their reservations are over.
	 *
	 * @throws Exception
	 */
	public function deleteSentBefore(int $time): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(Table::REMINDERS_SENT)->where($qb->expr()->lt('sent_at', $qb->createNamedParameter($time, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}
}
