<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use DateTimeZone;
use OCA\Interspace\Db\Blackout;
use OCA\Interspace\Db\BlackoutMapper;
use OCA\Interspace\Db\BlackoutTime;
use OCA\Interspace\Db\BlackoutTimeMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Db\ReservationSeriesMapper;
use OCA\Interspace\Db\ResourceBooking;
use OCA\Interspace\Domain\Enum\BlackoutConflictMode;
use OCA\Interspace\Domain\Enum\ChangeScope;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Domain\Recurrence\InvalidRecurrenceException;
use OCA\Interspace\Domain\Recurrence\Occurrence;
use OCA\Interspace\Domain\Recurrence\RecurrenceExpander;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\BlackoutInput;
use OCA\Interspace\Service\Input\InputReader;
use OCA\Interspace\Service\Input\ReservationInput;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;
use OCP\IUser;

/**
 * Blackouts block resources for maintenance, holidays and the like (#23).
 *
 * Only administrators of every affected resource may manage a blackout. Reservations it covers are
 * either kept or cancelled occurrence by occurrence, which notifies everybody involved.
 */
final class BlackoutService {
	use TTransactional;

	public const CODE_UNKNOWN_RESOURCE = 'unknown_resource';
	public const CODE_MIXED_SCHEDULES = 'mixed_schedules';
	private const MAX_RANGE = 93 * 86_400;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly BlackoutMapper $blackouts,
		private readonly BlackoutTimeMapper $times,
		private readonly BookableResourceMapper $resources,
		private readonly ReservationMapper $reservations,
		private readonly ReservationSeriesMapper $series,
		private readonly ReservationService $reservationService,
		private readonly ScheduleService $schedules,
		private readonly PermissionService $permissions,
		private readonly RecurrenceExpander $expander,
		private readonly ITimeFactory $time,
		private readonly IDBConnection $db,
	) {
	}

	/**
	 * Blackouts of resources the user administers.
	 *
	 * @return list<BlackoutSnapshot>
	 */
	public function list(IUser $user): array {
		$administered = [];
		foreach ($this->resources->findAll(includeHidden: true) as $resource) {
			if ($this->permissions->isResourceAdmin($user, $resource)) {
				$administered[$resource->getId()] = true;
			}
		}
		$snapshots = [];
		foreach ($this->blackouts->findAll() as $blackout) {
			$snapshot = $this->snapshot($blackout);
			if (array_filter($snapshot->resourceIds, static fn (int $id): bool => isset($administered[$id])) !== []) {
				$snapshots[] = $snapshot;
			}
		}
		return $snapshots;
	}

	/**
	 * Blackout occurrences of resources the user can see, for the schedule view.
	 *
	 * @param list<int> $resourceIds
	 * @return list<BlackoutPeriod> ordered by start
	 * @throws ValidationException for an empty or too long range
	 */
	public function periods(IUser $user, array $resourceIds, int $start, int $end): array {
		if ($end <= $start || $end - $start > self::MAX_RANGE) {
			throw ValidationException::single('end', 'invalid_range', 'The range must be positive and at most 93 days long');
		}
		$visible = array_map(
			static fn (BookableResource $r): int => $r->getId(),
			array_values(array_filter($this->resources->findByIds($resourceIds), fn (BookableResource $r): bool => $this->permissions->canView($user, $r))),
		);
		$times = $this->times->findOverlapping($visible, $start, $end);
		$titles = $this->titles($times);
		/** @var array<string, BlackoutPeriod> $periods */
		$periods = [];
		foreach ($times as $time) {
			$key = "{$time->getBlackoutId()}:{$time->getStartsAt()}";
			$existing = $periods[$key] ?? null;
			$periods[$key] = new BlackoutPeriod(
				$time->getBlackoutId(),
				$titles[$time->getBlackoutId()] ?? '',
				$time->getStartsAt(),
				$time->getEndsAt(),
				[...($existing?->resourceIds ?? []), $time->getResourceId()],
			);
		}
		return array_values($periods);
	}

	/**
	 * Reservation occurrences the blackout would cover.
	 *
	 * @return list<BlackoutConflict>
	 * @throws ValidationException
	 * @throws ForbiddenException
	 */
	public function conflicts(IUser $user, BlackoutInput $input): array {
		[$resources, $occurrences] = $this->plan($user, $input);
		return $this->findConflicts($resources, $occurrences);
	}

	/**
	 * @throws ValidationException
	 * @throws ForbiddenException
	 */
	public function create(IUser $user, BlackoutInput $input): BlackoutResult {
		[$resources, $occurrences] = $this->plan($user, $input);
		$blackout = new Blackout();
		$blackout->setCreatedBy($user->getUID());
		$blackout->setCreatedAt($this->time->getTime());
		$blackout = $this->atomic(function () use ($blackout, $input, $resources, $occurrences): Blackout {
			$saved = $this->blackouts->insert($this->apply($blackout, $input, $resources, $occurrences));
			$this->writeTimes($saved->getId(), $resources, $occurrences);
			return $saved;
		}, $this->db);
		return $this->settle($user, $blackout, $input->conflicts, $resources, $occurrences);
	}

	/**
	 * @throws NotFoundException
	 * @throws ValidationException
	 * @throws ForbiddenException
	 */
	public function update(IUser $user, int $id, BlackoutInput $input): BlackoutResult {
		$blackout = $this->find($id);
		$this->requireAdmin($user, $this->snapshot($blackout)->resourceIds);
		[$resources, $occurrences] = $this->plan($user, $input);
		$this->atomic(function () use ($blackout, $input, $resources, $occurrences): void {
			$this->blackouts->update($this->apply($blackout, $input, $resources, $occurrences));
			$this->times->deleteByBlackout($blackout->getId());
			$this->writeTimes($blackout->getId(), $resources, $occurrences);
		}, $this->db);
		return $this->settle($user, $blackout, $input->conflicts, $resources, $occurrences);
	}

	/**
	 * @throws NotFoundException
	 * @throws ForbiddenException
	 */
	public function delete(IUser $user, int $id): void {
		$blackout = $this->find($id);
		$this->requireAdmin($user, $this->snapshot($blackout)->resourceIds);
		$this->atomic(function () use ($blackout): void {
			$this->times->deleteByBlackout($blackout->getId());
			$this->blackouts->delete($blackout);
		}, $this->db);
	}

	/**
	 * Remove a deleted resource from all blackouts; blackouts without resources are deleted.
	 */
	public function forgetResource(int $resourceId): void {
		$this->times->deleteByResource($resourceId);
		foreach ($this->blackouts->findAll() as $blackout) {
			if ($this->times->findByBlackout($blackout->getId()) === []) {
				$this->blackouts->delete($blackout);
			}
		}
	}

	/**
	 * @throws NotFoundException
	 */
	public function find(int $id): Blackout {
		try {
			return $this->blackouts->findById($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException("Blackout {$id} does not exist");
		}
	}

	public function snapshot(Blackout $blackout): BlackoutSnapshot {
		$times = $this->times->findByBlackout($blackout->getId());
		$resourceIds = array_values(array_unique(array_map(static fn (BlackoutTime $t): int => $t->getResourceId(), $times)));
		sort($resourceIds);
		return new BlackoutSnapshot($blackout, $resourceIds, count(array_unique(array_map(static fn (BlackoutTime $t): int => $t->getStartsAt(), $times))));
	}

	/**
	 * Check permissions and references and compute the occurrences.
	 *
	 * @return array{non-empty-list<BookableResource>, non-empty-list<Occurrence>}
	 * @throws ValidationException
	 * @throws ForbiddenException
	 */
	private function plan(IUser $user, BlackoutInput $input): array {
		$found = [];
		foreach ($this->resources->findByIds($input->resourceIds) as $resource) {
			$found[$resource->getId()] = $resource;
		}
		$errors = new InputReader([]);
		$resources = [];
		foreach ($input->resourceIds as $index => $id) {
			if (!isset($found[$id])) {
				$errors->error("resourceIds.{$index}", self::CODE_UNKNOWN_RESOURCE, "Resource {$id} does not exist");
				continue;
			}
			$resources[] = $found[$id];
		}
		$errors->throwIfInvalid();
		/** @var non-empty-list<BookableResource> $resources every requested id was found */
		foreach ($resources as $resource) {
			$this->permissions->requireResourceAdmin($user, $resource);
		}
		if (count(array_unique(array_map(static fn (BookableResource $r): int => $r->getScheduleId(), $resources))) > 1) {
			throw ValidationException::single('resourceIds', self::CODE_MIXED_SCHEDULES, 'All resources of a blackout must belong to the same schedule');
		}
		$timeZone = new DateTimeZone($this->schedules->find($resources[0]->getScheduleId())->timeZoneName());
		try {
			$occurrences = $this->expander->expand($input->recurrence, $input->start->setTimezone($timeZone), $input->end->setTimezone($timeZone));
		} catch (InvalidRecurrenceException $e) {
			throw ValidationException::single('recurrence', ReservationInput::CODE_INVALID_RECURRENCE, $e->getMessage());
		}
		return [$resources, $occurrences];
	}

	/**
	 * @param non-empty-list<BookableResource> $resources
	 * @param non-empty-list<Occurrence> $occurrences
	 */
	private function apply(Blackout $blackout, BlackoutInput $input, array $resources, array $occurrences): Blackout {
		$blackout->setTitle($input->title);
		$blackout->setScheduleId($resources[0]->getScheduleId());
		$blackout->setStartsAt($occurrences[0]->start->getTimestamp());
		$blackout->setEndsAt($occurrences[0]->end->getTimestamp());
		$blackout->setRecurrence($input->recurrence === null ? null : json_encode($input->recurrence->toArray(), JSON_THROW_ON_ERROR));
		$blackout->setUpdatedAt($this->time->getTime());
		return $blackout;
	}

	/**
	 * @param non-empty-list<BookableResource> $resources
	 * @param non-empty-list<Occurrence> $occurrences
	 */
	private function writeTimes(int $blackoutId, array $resources, array $occurrences): void {
		foreach ($resources as $resource) {
			foreach ($occurrences as $occurrence) {
				$time = new BlackoutTime();
				$time->setBlackoutId($blackoutId);
				$time->setResourceId($resource->getId());
				$time->setStartsAt($occurrence->start->getTimestamp());
				$time->setEndsAt($occurrence->end->getTimestamp());
				$this->times->insert($time);
			}
		}
	}

	/**
	 * Keep or cancel the reservations the blackout covers.
	 *
	 * @param non-empty-list<BookableResource> $resources
	 * @param non-empty-list<Occurrence> $occurrences
	 */
	private function settle(IUser $user, Blackout $blackout, BlackoutConflictMode $mode, array $resources, array $occurrences): BlackoutResult {
		$conflicts = $this->findConflicts($resources, $occurrences);
		$cancelled = [];
		$kept = $conflicts;
		if ($mode === BlackoutConflictMode::Cancel) {
			$kept = [];
			foreach ($conflicts as $conflict) {
				try {
					$this->reservationService->delete($user, $conflict->reservationId, ChangeScope::This);
					$cancelled[] = $conflict;
				} catch (NotFoundException|ForbiddenException) {
					$kept[] = $conflict;
				}
			}
		}
		return new BlackoutResult($this->snapshot($blackout), $cancelled, $kept);
	}

	/**
	 * @param non-empty-list<BookableResource> $resources
	 * @param non-empty-list<Occurrence> $occurrences
	 * @return list<BlackoutConflict> ordered by start
	 */
	private function findConflicts(array $resources, array $occurrences): array {
		$bookings = $this->reservations->findBookings(
			array_map(static fn (BookableResource $r): int => $r->getId(), $resources),
			min(array_map(static fn (Occurrence $o): int => $o->start->getTimestamp(), $occurrences)),
			max(array_map(static fn (Occurrence $o): int => $o->end->getTimestamp(), $occurrences)),
			ReservationStatus::visible(),
		);
		/** @var array<int, list<ResourceBooking>> $byReservation */
		$byReservation = [];
		foreach ($bookings as $booking) {
			foreach ($occurrences as $occurrence) {
				if ($booking->startsAt < $occurrence->end->getTimestamp() && $booking->endsAt > $occurrence->start->getTimestamp()) {
					$byReservation[$booking->reservationId][] = $booking;
					break;
				}
			}
		}
		$seriesById = [];
		foreach ($this->series->findByIds(array_values(array_unique(array_map(static fn (array $b): int => $b[0]->seriesId, $byReservation)))) as $series) {
			$seriesById[$series->getId()] = $series;
		}
		$conflicts = [];
		foreach ($byReservation as $reservationId => $bookingsOfReservation) {
			$first = $bookingsOfReservation[0];
			$series = $seriesById[$first->seriesId] ?? null;
			if ($series !== null) {
				$conflicts[] = new BlackoutConflict(
					$reservationId,
					$series->getId(),
					$series->getTitle(),
					$series->getOwnerUid(),
					$first->startsAt,
					$first->endsAt,
					array_map(static fn (ResourceBooking $b): int => $b->resourceId, $bookingsOfReservation),
				);
			}
		}
		return $conflicts;
	}

	/**
	 * @param list<int> $resourceIds
	 * @throws ForbiddenException
	 */
	private function requireAdmin(IUser $user, array $resourceIds): void {
		foreach ($this->resources->findByIds($resourceIds) as $resource) {
			$this->permissions->requireResourceAdmin($user, $resource);
		}
	}

	/**
	 * @param list<BlackoutTime> $times
	 * @return array<int, string> title per blackout id
	 */
	private function titles(array $times): array {
		$titles = [];
		foreach ($this->blackouts->findByIds(array_values(array_unique(array_map(static fn (BlackoutTime $t): int => $t->getBlackoutId(), $times)))) as $blackout) {
			$titles[$blackout->getId()] = $blackout->getTitle();
		}
		return $titles;
	}
}
