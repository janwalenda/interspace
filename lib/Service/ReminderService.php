<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\ReminderSentMapper;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Domain\Reminder\ReminderPlanner;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Mail\ReservationMailer;
use OCA\Interspace\Service\Input\Reminders;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Sends the reminders that are due (#26). Run by a background job every few minutes; every
 * reminder is sent once, even if jobs overlap or run late.
 */
final class ReminderService {
	private const SECONDS_PER_MINUTE = 60;
	/** Sent reminders are kept a little longer than the longest reminder lead time. */
	private const KEEP_SENT = 8 * 86_400;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly ReservationMapper $reservations,
		private readonly ReminderSentMapper $sent,
		private readonly ReservationService $reservationService,
		private readonly ReservationMailer $mailer,
		private readonly ReminderPlanner $planner,
		private readonly ITimeFactory $time,
	) {
	}

	/**
	 * @return int number of reminders sent
	 */
	public function sendDue(): int {
		$now = $this->time->getTime();
		$candidates = $this->reservations->findReminderCandidates(
			$now,
			$now + Reminders::MAX_BEFORE_START * self::SECONDS_PER_MINUTE,
			$now + Reminders::MAX_BEFORE_END * self::SECONDS_PER_MINUTE,
		);
		$count = 0;
		foreach ($this->planner->due($candidates, $now) as $reminder) {
			if (!$this->sent->claim($reminder, $now)) {
				continue;
			}
			try {
				$snapshot = $this->reservationService->snapshot($reminder->seriesId);
			} catch (NotFoundException) {
				continue;
			}
			$occurrence = array_values(array_filter($snapshot->reservations, static fn (Reservation $r): bool => $r->getId() === $reminder->reservationId));
			if ($occurrence === []) {
				continue;
			}
			$this->mailer->reminder(new SeriesSnapshot($snapshot->series, $occurrence, $snapshot->resourceIds, $snapshot->participants, $snapshot->accessories, $snapshot->attributes), $reminder->kind);
			$count++;
		}
		$this->sent->deleteSentBefore($now - self::KEEP_SENT);
		return $count;
	}
}
