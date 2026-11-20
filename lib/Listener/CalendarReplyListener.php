<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Listener;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Calendar\Scheduling\PartStat;
use OCA\Interspace\Calendar\Scheduling\ReplyFactory;
use OCA\Interspace\Db\CalendarLink;
use OCA\Interspace\Db\CalendarLinkMapper;
use OCA\Interspace\Event\ReservationApprovedEvent;
use OCA\Interspace\Event\ReservationDeletedEvent;
use OCA\Interspace\Event\ReservationEvent;
use OCA\Interspace\Event\ReservationRejectedEvent;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Service\ReservationService;
use OCP\Calendar\IManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Updates the room's answer in the organizer's calendar when a reservation made from a Calendar
 * app event is approved, rejected or cancelled in Interspace.
 *
 * @template-implements IEventListener<Event>
 */
final class CalendarReplyListener implements IEventListener {
	private const PRINCIPAL_PREFIX = 'principals/users/';

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly CalendarLinkMapper $links,
		private readonly ReservationService $reservations,
		private readonly ReplyFactory $replies,
		private readonly IManager $calendarManager,
		private readonly LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof ReservationEvent) {
			return;
		}
		$link = $this->links->findBySeries($event->snapshot->series->getId());
		if ($link === null) {
			return;
		}
		if ($event instanceof ReservationApprovedEvent) {
			$this->answer($link, PartStat::Accepted);
		} elseif ($event instanceof ReservationRejectedEvent) {
			$this->links->delete($link);
			$this->answer($link, PartStat::Declined);
		} elseif ($event instanceof ReservationDeletedEvent && !$this->seriesExists($link->getSeriesId())) {
			$this->links->delete($link);
			$this->answer($link, PartStat::Declined);
		}
	}

	private function answer(CalendarLink $link, PartStat $partStat): void {
		$reply = $this->replies->calendar($link->getEventUid(), $link->getSequence(), $link->getOrganizerAddress(), $link->getRoomAddress(), $partStat);
		$handled = $this->calendarManager->handleIMipReply(
			self::PRINCIPAL_PREFIX . $link->getOrganizerUid(),
			$link->getRoomAddress(),
			$link->getOrganizerAddress(),
			$reply->serialize(),
		);
		if (!$handled) {
			$this->logger->warning('Could not update the room answer in the organizer\'s calendar', ['app' => Application::APP_ID, 'event' => $link->getEventUid()]);
		}
	}

	private function seriesExists(int $seriesId): bool {
		try {
			return $this->reservations->snapshot($seriesId)->reservations !== [];
		} catch (NotFoundException) {
			return false;
		}
	}
}
