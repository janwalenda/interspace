<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar\Scheduling;

use DateTimeZone;
use OCP\AppFramework\Utility\ITimeFactory;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\ITip\Message;

/**
 * Builds the iTIP REPLY with which a room answers the organizer of an event.
 */
final class ReplyFactory {
	private const PRODUCT_ID = '-//Interspace//Nextcloud resource booking//EN';
	/** Status code and description, a structured value ("2.0;Success"). */
	private const REQUEST_STATUS = ['2.0', 'Success'];

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly ITimeFactory $time,
	) {
	}

	/**
	 * @param string $organizerAddress mailto: URI of the organizer
	 * @param string $roomAddress mailto: URI of the room, exactly as the event lists it
	 */
	public function calendar(string $uid, int $sequence, string $organizerAddress, string $roomAddress, PartStat $partStat): VCalendar {
		$calendar = new VCalendar(['PRODID' => self::PRODUCT_ID, 'METHOD' => 'REPLY']);
		$event = $calendar->createComponent('VEVENT', [
			'UID' => $uid,
			'SEQUENCE' => $sequence,
			'DTSTAMP' => $this->time->now()->setTimezone(new DateTimeZone('UTC')),
			'ORGANIZER' => $organizerAddress,
			'REQUEST-STATUS' => self::REQUEST_STATUS,
		]);
		$event->add('ATTENDEE', $roomAddress, ['PARTSTAT' => $partStat->value]);
		$calendar->add($event);
		return $calendar;
	}

	/**
	 * The reply as iTIP message for Sabre's local delivery.
	 */
	public function message(string $uid, int $sequence, string $organizerAddress, string $roomAddress, PartStat $partStat): Message {
		$message = new Message();
		$message->uid = $uid;
		$message->component = 'VEVENT';
		$message->method = 'REPLY';
		$message->sequence = $sequence;
		$message->sender = $roomAddress;
		$message->recipient = $organizerAddress;
		$message->message = $this->calendar($uid, $sequence, $organizerAddress, $roomAddress, $partStat);
		return $message;
	}
}
