<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Controller\Serializer;

use OCA\Interspace\Controller\Serializer\ReservationSerializer;
use OCA\Interspace\Db\Participant;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Db\ReservationSeries;
use OCA\Interspace\Db\SeriesAccessory;
use OCA\Interspace\Domain\Enum\ParticipantRole;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Service\OccupancyEntry;
use OCA\Interspace\Service\SeriesSnapshot;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReservationSerializer::class)]
#[CoversClass(SeriesSnapshot::class)]
#[CoversClass(OccupancyEntry::class)]
#[UsesClass(Participant::class)]
#[UsesClass(Reservation::class)]
#[UsesClass(ReservationSeries::class)]
#[UsesClass(SeriesAccessory::class)]
#[UsesClass(ParticipantRole::class)]
#[UsesClass(ReservationStatus::class)]
final class ReservationSerializerTest extends TestCase {
	public function testReservationContainsSeriesDetailsAndPeople(): void {
		$series = ReservationSeries::fromRow(['id' => '2', 'reference' => 'ABC123', 'owner_uid' => 'alice', 'title' => 'Sync', 'description' => null, 'status' => '2', 'recurrence' => '{"type":"daily","interval":1,"count":2}']);
		$first = Reservation::fromRow(['id' => '10', 'series_id' => '2', 'starts_at' => '1799658000', 'ends_at' => '1799661600']);
		$second = Reservation::fromRow(['id' => '11', 'series_id' => '2', 'starts_at' => '1799744400', 'ends_at' => '1799748000']);
		$snapshot = new SeriesSnapshot($series, [$first, $second], [5, 6], [
			Participant::fromRow(['id' => '1', 'series_id' => '2', 'role' => '1', 'user_id' => 'bob']),
			Participant::fromRow(['id' => '2', 'series_id' => '2', 'role' => '2', 'user_id' => 'carol']),
			Participant::fromRow(['id' => '3', 'series_id' => '2', 'role' => '3', 'user_id' => null, 'email' => 'g@example.com', 'display_name' => 'Guest']),
		], [
			SeriesAccessory::fromRow(['id' => '1', 'series_id' => '2', 'accessory_id' => '4', 'quantity' => '2']),
		]);

		self::assertSame([
			'id' => 11,
			'seriesId' => 2,
			'reference' => 'ABC123',
			'title' => 'Sync',
			'description' => null,
			'start' => '2027-01-12T09:00:00+00:00',
			'end' => '2027-01-12T10:00:00+00:00',
			'status' => 'pending',
			'resourceIds' => [5, 6],
			'recurrence' => ['type' => 'daily', 'interval' => 1, 'count' => 2],
			'occurrences' => 2,
			'owner' => 'alice',
			'participants' => ['bob'],
			'invitees' => ['carol'],
			'guests' => [['email' => 'g@example.com', 'name' => 'Guest']],
			'accessories' => [['id' => 4, 'quantity' => 2]],
			'attributes' => [['attributeId' => 8, 'value' => true]],
			'reminders' => ['beforeStart' => null, 'beforeEnd' => null],
			'checkIn' => null,
			'canEdit' => false,
			'displayNames' => ['alice' => 'Alice Example', 'bob' => 'Bob Example', 'carol' => 'carol'],
		], $this->serializer()->reservation($second, $snapshot, false, [['attributeId' => 8, 'value' => true]]));
		self::assertTrue($snapshot->involves('carol'));
		self::assertTrue($snapshot->involves('alice'));
		self::assertFalse($snapshot->involves('dave'));
	}

	public function testOccupancyWithoutDetails(): void {
		$entry = new OccupancyEntry(7, 2, [5], 1_799_658_000, 1_799_661_600, ReservationStatus::Approved, false, null, null, null, false, false);

		self::assertSame([
			'id' => 7, 'seriesId' => 2, 'resourceIds' => [5], 'start' => '2027-01-11T09:00:00+00:00', 'end' => '2027-01-11T10:00:00+00:00',
			'status' => 'approved', 'isRecurring' => false, 'reference' => null, 'title' => null, 'owner' => null, 'isOwner' => false, 'canEdit' => false,
		], $this->serializer()->occupancy($entry));
	}

	private function serializer(): ReservationSerializer {
		$users = $this->createMock(IUserManager::class);
		// Carol's account is gone, so her user id stands in for the name.
		$users->method('getDisplayName')->willReturnCallback(static fn (string $uid): ?string => ['alice' => 'Alice Example', 'bob' => 'Bob Example'][$uid] ?? null);
		return new ReservationSerializer($users);
	}
}
