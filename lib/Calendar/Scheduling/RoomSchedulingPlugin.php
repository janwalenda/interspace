<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar\Scheduling;

use Sabre\CalDAV\Schedule\Plugin as SchedulePlugin;
use Sabre\DAV\Server;
use Sabre\DAV\ServerPlugin;
use Sabre\VObject\ITip\Message;

/**
 * Takes over the delivery of iTIP messages addressed to Interspace rooms.
 *
 * Without it Nextcloud would put the event into the room's own calendar and accept it whenever the
 * room is free, bypassing Interspace's rules. Instead, requests become reservations and the room
 * answers with ACCEPTED, TENTATIVE (waiting for approval) or DECLINED. The answer is delivered after
 * the organizer's event has been written, like Nextcloud does for its own rooms.
 */
final class RoomSchedulingPlugin extends ServerPlugin {
	public const NAME = 'interspace-room-scheduling';
	/** Before Sabre's local delivery (priority 100). */
	private const PRIORITY = 90;
	private const DELIVERED = '1.2;Message delivered locally';
	private const SCHEDULE_PLUGIN = 'caldav-schedule';

	private ?Server $server = null;
	/** @var list<Message> */
	private array $replies = [];

	public function __construct(
		private readonly RoomScheduler $scheduler,
		private readonly ReplyFactory $replyFactory,
	) {
	}

	#[\Override]
	public function getPluginName(): string {
		return self::NAME;
	}

	#[\Override]
	public function initialize(Server $server): void {
		$this->server = $server;
		$server->on('schedule', $this->schedule(...), self::PRIORITY);
		$server->on('afterCreateFile', $this->deliverReplies(...));
		$server->on('afterWriteContent', $this->deliverReplies(...));
	}

	/**
	 * Handle requests and cancellations for Interspace rooms; other messages go on to Nextcloud.
	 *
	 * @return bool|null false stops Sabre's own delivery
	 */
	public function schedule(Message $message): ?bool {
		$recipient = $message->recipient;
		if ($message->component !== 'VEVENT' || !$this->scheduler->isRoom($recipient)) {
			return null;
		}
		$sender = $message->sender;
		$uid = $message->uid;
		switch (strtoupper($message->method)) {
			case 'REQUEST':
				$partStat = $this->scheduler->request($sender, $recipient, $message->message);
				$this->replies[] = $this->replyFactory->message($uid, $message->sequence, $sender, $recipient, $partStat);
				break;
			case 'CANCEL':
				$this->scheduler->cancel($recipient, $uid);
				break;
			default:
				return null;
		}
		$message->scheduleStatus = self::DELIVERED;
		return false;
	}

	/**
	 * Deliver the rooms' answers into the organizers' calendars, now that their events exist.
	 */
	public function deliverReplies(): void {
		$schedule = $this->server?->getPlugin(self::SCHEDULE_PLUGIN);
		if (!$schedule instanceof SchedulePlugin) {
			return;
		}
		$replies = $this->replies;
		$this->replies = [];
		foreach ($replies as $reply) {
			$schedule->scheduleLocalDelivery($reply);
		}
	}
}
