<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Domain\CheckIn\CheckInPolicy;
use OCA\Interspace\Domain\CheckIn\CheckInState;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Event\ReservationCheckedOutEvent;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;

/**
 * Check-in, check-out and automatic release of reservations on resources that require check-in (#27).
 *
 * The owner, participants, invitees and administrators of the booked resources may check in and
 * out. Checking out early frees the rest of the occurrence.
 */
final class CheckInService {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly ReservationService $reservations,
		private readonly ReservationMapper $reservationMapper,
		private readonly BookableResourceMapper $resources,
		private readonly CheckInPolicy $policy,
		private readonly IEventDispatcher $events,
		private readonly ITimeFactory $time,
	) {
	}

	/**
	 * The check-in status of an occurrence, or null if its resources do not require check-in.
	 */
	public function state(IUser $user, Reservation $reservation, SeriesSnapshot $snapshot): ?CheckInState {
		$autoRelease = $this->autoRelease($snapshot);
		if ($autoRelease === false) {
			return null;
		}
		$now = $this->time->getTime();
		$approved = $snapshot->series->getReservationStatus() === ReservationStatus::Approved;
		$mayAct = $approved && $this->mayAct($user, $snapshot);
		return new CheckInState(
			$reservation->getCheckedInAt(),
			$reservation->getCheckedOutAt(),
			$reservation->getCheckedInAt() === null ? $this->policy->releaseAt($reservation->getStartsAt(), $autoRelease) : null,
			$mayAct && $this->policy->canCheckIn($now, $reservation->getStartsAt(), $reservation->getEndsAt(), $reservation->getCheckedInAt()),
			$mayAct && $this->policy->canCheckOut($now, $reservation->getEndsAt(), $reservation->getCheckedInAt(), $reservation->getCheckedOutAt()),
		);
	}

	/**
	 * @throws NotFoundException
	 * @throws ForbiddenException
	 * @throws ConflictException if check-in is not required, not open yet or already done
	 */
	public function checkIn(IUser $user, int $reservationId): SelectedReservation {
		$selected = $this->requireAllowed($user, $reservationId);
		$reservation = $selected->reservation;
		$now = $this->time->getTime();
		if (!$this->policy->canCheckIn($now, $reservation->getStartsAt(), $reservation->getEndsAt(), $reservation->getCheckedInAt())) {
			throw new ConflictException('Check-in is possible from 15 minutes before the start until the end, once');
		}
		$reservation->setCheckedInAt($now);
		$this->reservationMapper->update($reservation);
		return $this->reservations->find($reservationId);
	}

	/**
	 * @throws NotFoundException
	 * @throws ForbiddenException
	 * @throws ConflictException if nobody checked in yet, or the occurrence is over or checked out
	 */
	public function checkOut(IUser $user, int $reservationId): SelectedReservation {
		$selected = $this->requireAllowed($user, $reservationId);
		$reservation = $selected->reservation;
		$now = $this->time->getTime();
		if (!$this->policy->canCheckOut($now, $reservation->getEndsAt(), $reservation->getCheckedInAt(), $reservation->getCheckedOutAt())) {
			throw new ConflictException('Only a checked-in occurrence that has not ended can be checked out');
		}
		$freed = clone $reservation;
		$reservation->setCheckedOutAt($now);
		if ($now > $reservation->getStartsAt()) {
			$reservation->setEndsAt($now);
		}
		$this->reservationMapper->update($reservation);
		$snapshot = $selected->snapshot;
		$this->events->dispatchTyped(new ReservationCheckedOutEvent(
			new SeriesSnapshot($snapshot->series, [$freed], $snapshot->resourceIds, $snapshot->participants, $snapshot->accessories, $snapshot->attributes),
			$user->getUID(),
		));
		return $this->reservations->find($reservationId);
	}

	/**
	 * Release running occurrences nobody checked in to in time.
	 *
	 * @return int number of released occurrences
	 */
	public function releaseDue(): int {
		$now = $this->time->getTime();
		$count = 0;
		foreach ($this->reservationMapper->findReleaseCandidates($now) as $candidate) {
			if (!$this->policy->isReleaseDue($now, $candidate->start, $candidate->end, $candidate->autoReleaseAfter, null)) {
				continue;
			}
			try {
				$this->reservations->release($candidate->reservationId);
				$count++;
			} catch (NotFoundException) {
				// Deleted in the meantime.
			}
		}
		return $count;
	}

	/**
	 * @throws NotFoundException
	 * @throws ForbiddenException
	 * @throws ConflictException
	 */
	private function requireAllowed(IUser $user, int $reservationId): SelectedReservation {
		$selected = $this->reservations->find($reservationId);
		if ($this->autoRelease($selected->snapshot) === false) {
			throw new ConflictException('The booked resources do not require check-in');
		}
		if (!$this->mayAct($user, $selected->snapshot)) {
			throw new ForbiddenException('Only people involved in the reservation may check in or out');
		}
		if ($selected->snapshot->series->getReservationStatus() !== ReservationStatus::Approved) {
			throw new ConflictException('Only approved reservations can be checked in or out');
		}
		return $selected;
	}

	private function mayAct(IUser $user, SeriesSnapshot $snapshot): bool {
		return $snapshot->involves($user->getUID()) || $this->reservations->canManage($user, $snapshot);
	}

	/**
	 * False if no booked resource requires check-in, otherwise the shortest automatic release time
	 * (null if none releases automatically).
	 */
	private function autoRelease(SeriesSnapshot $snapshot): int|false|null {
		$requiring = array_filter($this->resources->findByIds($snapshot->resourceIds), static fn (BookableResource $r): bool => $r->getRequiresCheckIn());
		if ($requiring === []) {
			return false;
		}
		$times = array_filter(array_map(static fn (BookableResource $r): ?int => $r->getAutoReleaseAfter(), $requiring), static fn (?int $m): bool => $m !== null);
		return $times === [] ? null : min($times);
	}
}
