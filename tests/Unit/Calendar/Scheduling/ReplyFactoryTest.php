<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Calendar\Scheduling;

use DateTimeImmutable;
use OCA\Interspace\Calendar\Scheduling\PartStat;
use OCA\Interspace\Calendar\Scheduling\ReplyFactory;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReplyFactory::class)]
#[CoversClass(PartStat::class)]
#[UsesClass(ReservationStatus::class)]
final class ReplyFactoryTest extends TestCase {
	public function testReplyCarriesTheRoomsAnswer(): void {
		$time = $this->createStub(ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-11-20T12:00:00+01:00'));
		$message = (new ReplyFactory($time))->message('event-1', 4, 'mailto:alice@example.com', 'mailto:interspace-room-3@example.com', PartStat::Tentative);

		self::assertSame('REPLY', $message->method);
		self::assertSame('mailto:interspace-room-3@example.com', $message->sender);
		self::assertSame('mailto:alice@example.com', $message->recipient);
		self::assertSame(4, $message->sequence);
		$ics = $message->message->serialize();
		self::assertStringContainsString("METHOD:REPLY\r\n", $ics);
		self::assertStringContainsString("UID:event-1\r\n", $ics);
		self::assertStringContainsString("SEQUENCE:4\r\n", $ics);
		self::assertStringContainsString("DTSTAMP:20261120T110000Z\r\n", $ics);
		self::assertStringContainsString("ORGANIZER:mailto:alice@example.com\r\n", $ics);
		self::assertStringContainsString("ATTENDEE;PARTSTAT=TENTATIVE:mailto:interspace-room-3@example.com\r\n", $ics);
		self::assertStringContainsString("REQUEST-STATUS:2.0;Success\r\n", $ics);
	}

	public function testReservationStatusMapsToTheAnswer(): void {
		self::assertSame(PartStat::Accepted, PartStat::of(ReservationStatus::Approved));
		self::assertSame(PartStat::Tentative, PartStat::of(ReservationStatus::Pending));
		self::assertSame(PartStat::Declined, PartStat::of(ReservationStatus::Rejected));
		self::assertSame(PartStat::Declined, PartStat::of(ReservationStatus::Cancelled));
	}
}
