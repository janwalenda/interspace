<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Listener;

use OCA\Interspace\Event\ReservationApprovedEvent;
use OCA\Interspace\Event\ReservationCreatedEvent;
use OCA\Interspace\Event\ReservationDeletedEvent;
use OCA\Interspace\Event\ReservationRejectedEvent;
use OCA\Interspace\Event\ReservationUpdatedEvent;
use OCA\Interspace\Notification\ReservationNotifications;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Sends Nextcloud notifications for reservation events.
 *
 * @template-implements IEventListener<Event>
 */
final class ReservationNotificationListener implements IEventListener {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly ReservationNotifications $notifications,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		match (true) {
			$event instanceof ReservationCreatedEvent => $this->notifications->created($event->snapshot, $event->actorUid),
			$event instanceof ReservationUpdatedEvent => $this->notifications->updated($event->snapshot, $event->actorUid),
			// Also covers releases, which are deletions dispatched under their own class.
			$event instanceof ReservationDeletedEvent => $this->notifications->deleted($event->snapshot),
			$event instanceof ReservationApprovedEvent => $this->notifications->approved($event->snapshot, $event->actorUid),
			$event instanceof ReservationRejectedEvent => $this->notifications->rejected($event->snapshot, $event->actorUid, $event->reason),
			default => null,
		};
	}
}
