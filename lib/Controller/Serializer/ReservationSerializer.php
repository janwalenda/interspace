<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller\Serializer;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\Interspace\Db\Participant;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Db\SeriesAccessory;
use OCA\Interspace\Domain\CheckIn\CheckInState;
use OCA\Interspace\Domain\Enum\ParticipantRole;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\OccupancyEntry;
use OCA\Interspace\Service\SeriesSnapshot;
use OCP\IUserManager;

/**
 * Converts reservations into their API representation. Times are ISO 8601 in UTC.
 *
 * @psalm-import-type InterspaceAttributeValues from ResponseDefinitions
 * @psalm-import-type InterspaceOccupancy from ResponseDefinitions
 * @psalm-import-type InterspaceReservation from ResponseDefinitions
 */
final class ReservationSerializer {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly IUserManager $userManager,
	) {
	}

	/**
	 * @return InterspaceOccupancy
	 */
	public function occupancy(OccupancyEntry $entry): array {
		return [
			'id' => $entry->reservationId,
			'seriesId' => $entry->seriesId,
			'resourceIds' => $entry->resourceIds,
			'start' => self::time($entry->start),
			'end' => self::time($entry->end),
			'status' => $entry->status->key(),
			'isRecurring' => $entry->isRecurring,
			'reference' => $entry->reference,
			'title' => $entry->title,
			'owner' => $entry->ownerUid,
			'isOwner' => $entry->isOwner,
			'canEdit' => $entry->canEdit,
		];
	}

	/**
	 * @param InterspaceAttributeValues $attributes custom attribute values the viewer may see
	 * @return InterspaceReservation
	 */
	public function reservation(Reservation $reservation, SeriesSnapshot $snapshot, bool $canEdit, array $attributes = [], ?CheckInState $checkIn = null): array {
		$series = $snapshot->series;
		$recurrence = $series->getRecurrence();
		/** @var array<string, mixed>|null $recurrenceData */
		$recurrenceData = $recurrence === null ? null : json_decode($recurrence, true, flags: JSON_THROW_ON_ERROR);
		$userIds = static fn (ParticipantRole $role): array => array_values(array_filter(array_map(
			static fn (Participant $p): ?string => $p->getUserId(),
			$snapshot->participantsWithRole($role),
		), static fn (?string $id): bool => $id !== null));
		$participants = $userIds(ParticipantRole::Participant);
		$invitees = $userIds(ParticipantRole::Invitee);
		$displayNames = [];
		foreach ([$series->getOwnerUid(), ...$participants, ...$invitees] as $userId) {
			$displayNames[$userId] = $this->userManager->getDisplayName($userId) ?? $userId;
		}

		return [
			'id' => $reservation->getId(),
			'seriesId' => $series->getId(),
			'reference' => $series->getReference(),
			'title' => $series->getTitle(),
			'description' => $series->getDescription(),
			'start' => self::time($reservation->getStartsAt()),
			'end' => self::time($reservation->getEndsAt()),
			'status' => $series->getReservationStatus()->key(),
			'resourceIds' => $snapshot->resourceIds,
			'recurrence' => $recurrenceData,
			'occurrences' => count($snapshot->reservations),
			'owner' => $series->getOwnerUid(),
			'participants' => $participants,
			'invitees' => $invitees,
			'guests' => array_map(
				static fn (Participant $p): array => ['email' => $p->getEmail() ?? '', 'name' => $p->getDisplayName()],
				$snapshot->participantsWithRole(ParticipantRole::Guest),
			),
			'accessories' => array_map(
				static fn (SeriesAccessory $a): array => ['id' => $a->getAccessoryId(), 'quantity' => $a->getQuantity()],
				$snapshot->accessories,
			),
			'attributes' => $attributes,
			'reminders' => ['beforeStart' => $series->getReminderStart(), 'beforeEnd' => $series->getReminderEnd()],
			'checkIn' => $checkIn === null ? null : [
				'checkedInAt' => $checkIn->checkedInAt === null ? null : self::time($checkIn->checkedInAt),
				'checkedOutAt' => $checkIn->checkedOutAt === null ? null : self::time($checkIn->checkedOutAt),
				'releaseAt' => $checkIn->releaseAt === null ? null : self::time($checkIn->releaseAt),
				'canCheckIn' => $checkIn->canCheckIn,
				'canCheckOut' => $checkIn->canCheckOut,
			],
			'canEdit' => $canEdit,
			'displayNames' => $displayNames,
		];
	}

	private static function time(int $timestamp): string {
		return (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM);
	}
}
