<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Listener;

use OCA\Interspace\Event\ReservationEvent;
use OCA\Interspace\Service\WaitlistService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Tells people on the waitlist right away when a reservation that may have blocked their time is
 * cancelled, released, rejected, shortened or moved. The NotifyWaitlist job covers everything else,
 * such as removed blackouts.
 *
 * @template-implements IEventListener<Event>
 */
final class WaitlistListener implements IEventListener {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly WaitlistService $waitlist,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ReservationEvent) {
			$this->waitlist->notifyFreed($event->snapshot->resourceIds);
		}
	}
}
