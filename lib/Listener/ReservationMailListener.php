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
use OCA\Interspace\Event\ReservationReleasedEvent;
use OCA\Interspace\Event\ReservationUpdatedEvent;
use OCA\Interspace\Mail\ReservationMailer;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Sends notification mails for reservation events.
 *
 * @template-implements IEventListener<Event>
 */
final class ReservationMailListener implements IEventListener {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly ReservationMailer $mailer,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		match (true) {
			$event instanceof ReservationCreatedEvent => $this->mailer->created($event->snapshot, $event->actorUid),
			$event instanceof ReservationUpdatedEvent => $this->mailer->updated($event->snapshot, $event->actorUid),
			// Before deletions: a release is a deletion with a mail of its own.
			$event instanceof ReservationReleasedEvent => $this->mailer->released($event->snapshot),
			$event instanceof ReservationDeletedEvent => $this->mailer->deleted($event->snapshot, $event->actorUid),
			$event instanceof ReservationApprovedEvent => $this->mailer->approved($event->snapshot, $event->actorUid),
			$event instanceof ReservationRejectedEvent => $this->mailer->rejected($event->snapshot, $event->actorUid, $event->reason),
			default => null,
		};
	}
}
