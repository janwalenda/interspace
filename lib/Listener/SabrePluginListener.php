<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Listener;

use OCA\Interspace\Calendar\Scheduling\ReplyFactory;
use OCA\Interspace\Calendar\Scheduling\RoomScheduler;
use OCA\Interspace\Calendar\Scheduling\RoomSchedulingPlugin;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\SabrePluginEvent;

/**
 * Adds the room scheduling plugin to Nextcloud's DAV server.
 *
 * @template-implements IEventListener<Event>
 */
final class SabrePluginListener implements IEventListener {
	/** Dispatched by the DAV app with a SabrePluginEvent when it sets up its server. */
	public const EVENT = 'OCA\DAV\Connector\Sabre::addPlugin';

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly RoomScheduler $scheduler,
		private readonly ReplyFactory $replies,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		$server = $event instanceof SabrePluginEvent ? $event->getServer() : null;
		if ($server !== null) {
			$server->addPlugin(new RoomSchedulingPlugin($this->scheduler, $this->replies));
		}
	}
}
