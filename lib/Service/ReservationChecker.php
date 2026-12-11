<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use DateTimeZone;
use OCA\Interspace\Db\Accessory;
use OCA\Interspace\Db\AccessoryBooking;
use OCA\Interspace\Db\AccessoryMapper;
use OCA\Interspace\Db\BlackoutMapper;
use OCA\Interspace\Db\BlackoutTime;
use OCA\Interspace\Db\BlackoutTimeMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Db\ResourceAccessoryMapper;
use OCA\Interspace\Db\ResourceBooking;
use OCA\Interspace\Db\SeriesAccessoryMapper;
use OCA\Interspace\Domain\Recurrence\Occurrence;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use OCA\Interspace\Domain\Validation\AccessoryBinding;
use OCA\Interspace\Domain\Validation\ExistingAccessoryBooking;
use OCA\Interspace\Domain\Validation\ExistingBlackout;
use OCA\Interspace\Domain\Validation\ExistingBooking;
use OCA\Interspace\Domain\Validation\OwnerBooking;
use OCA\Interspace\Domain\Validation\RequestedAccessory;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ReservationValidator;
use OCA\Interspace\Domain\Validation\ResourceConstraints;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;

/**
 * Prepares the domain validation of a reservation from persisted data.
 */
final class ReservationChecker {
	private const SECONDS_PER_MINUTE = 60;
	/** A leap year in seconds. */
	private const YEAR = 366 * 86_400;

	private readonly ReservationValidator $validator;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly ReservationMapper $reservations,
		private readonly BlackoutTimeMapper $blackoutTimes,
		private readonly BlackoutMapper $blackouts,
		private readonly AccessoryMapper $accessories,
		private readonly ResourceAccessoryMapper $accessoryBindings,
		private readonly SeriesAccessoryMapper $seriesAccessories,
		private readonly PermissionService $permissions,
		private readonly QuotaService $quotas,
		private readonly SettingsService $settings,
		private readonly ITimeFactory $time,
	) {
		$this->validator = ReservationValidator::withDefaultRules();
	}

	/**
	 * @param non-empty-list<BookableResource> $resources all from the same schedule
	 * @param non-empty-list<Occurrence> $occurrences
	 * @param list<int> $replacedReservationIds occurrences that the change replaces; they do not conflict
	 * @param array<int, int> $accessoryQuantities requested quantities keyed by accessory ID
	 * @return list<RuleViolation>
	 * @param string $ownerUid owner of the reservation, for quotas; defaults to the user
	 */
	public function check(
		IUser $user,
		SlotLayout $layout,
		DateTimeZone $timeZone,
		array $resources,
		array $occurrences,
		int $participantCount,
		array $replacedReservationIds = [],
		array $accessoryQuantities = [],
		string $ownerUid = '',
	): array {
		$constraints = array_map(static fn (BookableResource $r): ResourceConstraints => new ResourceConstraints(
			id: $r->getId(),
			name: $r->getName(),
			status: $r->getResourceStatus(),
			layout: $layout,
			timeZone: $timeZone,
			minDuration: $r->getMinDuration(),
			maxDuration: $r->getMaxDuration(),
			minNotice: $r->getMinNotice(),
			maxNotice: $r->getMaxNotice(),
			bufferTime: $r->getBufferTime(),
			maxParticipants: $r->getMaxParticipants(),
			allowMultiDay: $r->getAllowMultiDay(),
		), $resources);

		$bookable = [];
		foreach ($resources as $resource) {
			if ($this->permissions->canBook($user, $resource)) {
				$bookable[] = $resource->getId();
			}
		}

		$accessories = $this->requestedAccessories($resources, $accessoryQuantities);
		// Administrators of every booked resource are not limited by quotas.
		$exempt = array_filter($resources, fn (BookableResource $r): bool => !$this->permissions->isResourceAdmin($user, $r)) === [];
		$quotas = $exempt ? [] : $this->quotas->limitsFor($ownerUid === '' ? $user->getUID() : $ownerUid, $resources);

		return $this->validator->validate(new ReservationRequest(
			occurrences: $occurrences,
			resources: $constraints,
			now: $this->time->now(),
			bookableResourceIds: $bookable,
			existingBookings: $this->existingBookings($resources, $occurrences, $replacedReservationIds),
			participantCount: $participantCount,
			blackouts: $this->blackoutsAround($resources, $occurrences),
			accessories: $accessories,
			accessoryBookings: $this->accessoryBookings($accessories, $occurrences, $replacedReservationIds),
			quotas: $quotas,
			ownerBookings: $quotas === [] ? [] : $this->ownerBookings($ownerUid === '' ? $user->getUID() : $ownerUid, $occurrences, $replacedReservationIds),
		));
	}

	/**
	 * The requested accessories and those the resources require a minimum quantity of.
	 *
	 * @param non-empty-list<BookableResource> $resources
	 * @param array<int, int> $quantities
	 * @return list<RequestedAccessory>
	 */
	private function requestedAccessories(array $resources, array $quantities): array {
		$ids = array_keys($quantities);
		foreach ($this->accessoryBindings->findByResources(array_map(static fn (BookableResource $r): int => $r->getId(), $resources)) as $binding) {
			if (($binding->getMinQuantity() ?? 0) > 0) {
				$ids[] = $binding->getAccessoryId();
			}
		}
		$ids = array_values(array_unique($ids));
		$bindings = [];
		foreach ($this->accessoryBindings->findByAccessories($ids) as $binding) {
			$bindings[$binding->getAccessoryId()][] = new AccessoryBinding($binding->getResourceId(), $binding->getMinQuantity(), $binding->getMaxQuantity());
		}
		return array_map(static fn (Accessory $a): RequestedAccessory => new RequestedAccessory(
			$a->getId(),
			$a->getName(),
			$quantities[$a->getId()] ?? 0,
			$a->getQuantity(),
			$bindings[$a->getId()] ?? [],
		), $this->accessories->findByIds($ids));
	}

	/**
	 * Blocking uses of the requested, limited accessories between the first and the last occurrence.
	 *
	 * @param list<RequestedAccessory> $accessories
	 * @param non-empty-list<Occurrence> $occurrences
	 * @param list<int> $replacedReservationIds
	 * @return list<ExistingAccessoryBooking>
	 */
	private function accessoryBookings(array $accessories, array $occurrences, array $replacedReservationIds): array {
		$limited = array_values(array_map(
			static fn (RequestedAccessory $a): int => $a->id,
			array_filter($accessories, static fn (RequestedAccessory $a): bool => $a->quantity > 0 && $a->available !== null),
		));
		$replaced = array_flip($replacedReservationIds);
		$bookings = $this->seriesAccessories->findBookings(
			$limited,
			min(array_map(static fn (Occurrence $o): int => $o->start->getTimestamp(), $occurrences)),
			max(array_map(static fn (Occurrence $o): int => $o->end->getTimestamp(), $occurrences)),
			$this->settings->blockingStatuses(),
		);
		return array_values(array_map(
			static fn (AccessoryBooking $b): ExistingAccessoryBooking => new ExistingAccessoryBooking($b->accessoryId, $b->startsAt, $b->endsAt, $b->quantity),
			array_filter($bookings, static fn (AccessoryBooking $b): bool => !isset($replaced[$b->reservationId])),
		));
	}

	/**
	 * Blackout occurrences of the resources between the first and the last occurrence.
	 *
	 * @param non-empty-list<BookableResource> $resources
	 * @param non-empty-list<Occurrence> $occurrences
	 * @return list<ExistingBlackout>
	 */
	private function blackoutsAround(array $resources, array $occurrences): array {
		$times = $this->blackoutTimes->findOverlapping(
			array_map(static fn (BookableResource $r): int => $r->getId(), $resources),
			min(array_map(static fn (Occurrence $o): int => $o->start->getTimestamp(), $occurrences)),
			max(array_map(static fn (Occurrence $o): int => $o->end->getTimestamp(), $occurrences)),
		);
		$titles = [];
		foreach ($this->blackouts->findByIds(array_values(array_unique(array_map(static fn (BlackoutTime $t): int => $t->getBlackoutId(), $times)))) as $blackout) {
			$titles[$blackout->getId()] = $blackout->getTitle();
		}
		return array_map(static fn (BlackoutTime $t): ExistingBlackout => new ExistingBlackout(
			$t->getResourceId(),
			$t->getStartsAt(),
			$t->getEndsAt(),
			$titles[$t->getBlackoutId()] ?? '',
		), $times);
	}

	/**
	 * The owner's other reservations within a year around the occurrences, so every day, week, month
	 * and year an occurrence falls in is covered.
	 *
	 * @param non-empty-list<Occurrence> $occurrences
	 * @param list<int> $replacedReservationIds
	 * @return list<OwnerBooking>
	 */
	private function ownerBookings(string $ownerUid, array $occurrences, array $replacedReservationIds): array {
		$replaced = array_flip($replacedReservationIds);
		$byReservation = [];
		foreach ($this->reservations->findBookingsOfOwner(
			$ownerUid,
			min(array_map(static fn (Occurrence $o): int => $o->start->getTimestamp(), $occurrences)) - self::YEAR,
			max(array_map(static fn (Occurrence $o): int => $o->end->getTimestamp(), $occurrences)) + self::YEAR,
			$this->settings->blockingStatuses(),
		) as $booking) {
			if (!isset($replaced[$booking->reservationId])) {
				$byReservation[$booking->reservationId][] = $booking;
			}
		}
		return array_values(array_map(
			static fn (array $bookings): OwnerBooking => new OwnerBooking($bookings[0]->startsAt, $bookings[0]->endsAt, array_map(static fn (ResourceBooking $b): int => $b->resourceId, $bookings)),
			$byReservation,
		));
	}

	/**
	 * Blocking bookings around the occurrences, widened by the largest buffer time.
	 *
	 * @param non-empty-list<BookableResource> $resources
	 * @param non-empty-list<Occurrence> $occurrences
	 * @param list<int> $replacedReservationIds
	 * @return list<ExistingBooking>
	 */
	private function existingBookings(array $resources, array $occurrences, array $replacedReservationIds): array {
		$buffer = max(array_map(static fn (BookableResource $r): int => $r->getBufferTime() ?? 0, $resources)) * self::SECONDS_PER_MINUTE;
		$start = min(array_map(static fn (Occurrence $o): int => $o->start->getTimestamp(), $occurrences)) - $buffer;
		$end = max(array_map(static fn (Occurrence $o): int => $o->end->getTimestamp(), $occurrences)) + $buffer;
		$replaced = array_flip($replacedReservationIds);

		$bookings = $this->reservations->findBookings(
			array_map(static fn (BookableResource $r): int => $r->getId(), $resources),
			$start,
			$end,
			$this->settings->blockingStatuses(),
		);
		return array_values(array_map(
			static fn (ResourceBooking $b): ExistingBooking => new ExistingBooking($b->resourceId, $b->startsAt, $b->endsAt),
			array_filter($bookings, static fn (ResourceBooking $b): bool => !isset($replaced[$b->reservationId])),
		));
	}
}
