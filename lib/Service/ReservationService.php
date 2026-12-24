<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use DateTimeZone;
use OCA\Interspace\Db\Accessory;
use OCA\Interspace\Db\AccessoryMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\Participant;
use OCA\Interspace\Db\ParticipantMapper;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Db\ReservationSeries;
use OCA\Interspace\Db\ReservationSeriesMapper;
use OCA\Interspace\Db\ResourceBooking;
use OCA\Interspace\Db\Schedule;
use OCA\Interspace\Db\SeriesAccessory;
use OCA\Interspace\Db\SeriesAccessoryMapper;
use OCA\Interspace\Db\SeriesResource;
use OCA\Interspace\Db\SeriesResourceMapper;
use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCA\Interspace\Domain\Enum\ChangeScope;
use OCA\Interspace\Domain\Enum\ParticipantRole;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Domain\Recurrence\InvalidRecurrenceException;
use OCA\Interspace\Domain\Recurrence\RecurrenceExpander;
use OCA\Interspace\Domain\Recurrence\RecurrenceRule;
use OCA\Interspace\Event\ReservationApprovedEvent;
use OCA\Interspace\Event\ReservationCreatedEvent;
use OCA\Interspace\Event\ReservationDeletedEvent;
use OCA\Interspace\Event\ReservationRejectedEvent;
use OCA\Interspace\Event\ReservationReleasedEvent;
use OCA\Interspace\Event\ReservationUpdatedEvent;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\RuleViolationException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\InputReader;
use OCA\Interspace\Service\Input\Reminders;
use OCA\Interspace\Service\Input\ReservationInput;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;

/**
 * Creates, changes and deletes reservation series.
 *
 * Changing or deleting works on an occurrence with a scope: "this" detaches the occurrence into a
 * series of its own, "future" splits the series at the occurrence, "all" rebuilds the whole series.
 * Owners and administrators of a booked resource may change a series.
 */
final class ReservationService {
	use TTransactional;

	public const REFERENCE_LENGTH = 12;
	public const MAX_OCCUPANCY_RANGE = 93 * 86_400;
	public const CODE_UNKNOWN_RESOURCE = 'unknown_resource';
	public const CODE_MIXED_SCHEDULES = 'mixed_schedules';
	public const CODE_UNKNOWN_USER = 'unknown_user';
	public const CODE_UNKNOWN_ACCESSORY = 'unknown_accessory';
	public const CODE_OWNER_AS_PARTICIPANT = 'owner_as_participant';
	public const CODE_INVALID_RANGE = 'invalid_range';
	public const MAX_REASON_LENGTH = 1000;
	private const DATE_FORMAT = 'Y-m-d';

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly ReservationSeriesMapper $series,
		private readonly ReservationMapper $reservations,
		private readonly SeriesResourceMapper $seriesResources,
		private readonly ParticipantMapper $participants,
		private readonly SeriesAccessoryMapper $seriesAccessories,
		private readonly AccessoryMapper $accessories,
		private readonly AttributeService $attributes,
		private readonly BookableResourceMapper $resources,
		private readonly ScheduleService $schedules,
		private readonly PermissionService $permissions,
		private readonly ReservationChecker $checker,
		private readonly RecurrenceExpander $expander,
		private readonly IUserManager $userManager,
		private readonly ISecureRandom $random,
		private readonly ITimeFactory $time,
		private readonly IEventDispatcher $events,
		private readonly IDBConnection $db,
	) {
	}

	/**
	 * @throws NotFoundException
	 */
	public function find(int $reservationId): SelectedReservation {
		try {
			$reservation = $this->reservations->findById($reservationId);
		} catch (DoesNotExistException) {
			throw NotFoundException::entity('Reservation', $reservationId);
		}
		$snapshot = $this->snapshot($reservation->getSeriesId());
		foreach ($snapshot->reservations as $index => $candidate) {
			if ($candidate->getId() === $reservationId) {
				return new SelectedReservation($candidate, $snapshot, $index);
			}
		}
		throw NotFoundException::entity('Reservation', $reservationId);
	}

	/**
	 * @throws NotFoundException
	 */
	public function snapshot(int $seriesId): SeriesSnapshot {
		try {
			$series = $this->series->findById($seriesId);
		} catch (DoesNotExistException) {
			throw NotFoundException::entity('Reservation series', $seriesId);
		}
		return new SeriesSnapshot(
			$series,
			$this->reservations->findBySeries($seriesId),
			array_map(static fn (SeriesResource $link): int => $link->getResourceId(), $this->seriesResources->findBySeries($seriesId)),
			$this->participants->findBySeries($seriesId),
			$this->seriesAccessories->findBySeries($seriesId),
			$this->attributes->valuesOf(AttributeEntity::Reservation, [$seriesId])[$seriesId] ?? [],
		);
	}

	/**
	 * Custom attribute values of a series as the user may see them.
	 *
	 * @return list<array{attributeId: int, value: string|bool}>
	 */
	public function attributesFor(IUser $user, SeriesSnapshot $snapshot): array {
		return $this->attributes->present(AttributeEntity::Reservation, $snapshot->attributes, $this->canDecide($user, $snapshot));
	}

	/**
	 * Owners and administrators of any booked resource may change and delete a series.
	 */
	public function canManage(IUser $user, SeriesSnapshot $snapshot): bool {
		return $snapshot->isOwner($user->getUID()) || $this->canDecide($user, $snapshot);
	}

	/**
	 * Title, description and participants are visible to managers, participants and invitees.
	 */
	public function canSeeDetails(IUser $user, SeriesSnapshot $snapshot): bool {
		return $snapshot->involves($user->getUID()) || $this->canManage($user, $snapshot);
	}

	/**
	 * @throws ValidationException for invalid references or people
	 * @throws RuleViolationException if booking rules are broken
	 */
	public function create(IUser $owner, ReservationInput $input): SeriesSnapshot {
		$plan = $this->plan($owner, $owner->getUID(), $input, []);
		$snapshot = $this->atomic(fn (): SeriesSnapshot => $this->persistNewSeries($owner->getUID(), $input, $plan), $this->db);
		$this->events->dispatchTyped(new ReservationCreatedEvent($snapshot, $owner->getUID()));
		return $snapshot;
	}

	/**
	 * @return SeriesSnapshot the changed or newly created series
	 * @throws NotFoundException
	 * @throws ForbiddenException
	 * @throws ValidationException
	 * @throws RuleViolationException
	 */
	public function update(IUser $actor, int $reservationId, ChangeScope $scope, ReservationInput $input): SeriesSnapshot {
		$selected = $this->find($reservationId);
		$this->requireManage($actor, $selected->snapshot);
		$scope = $this->effectiveScope($selected, $scope);
		$ownerUid = $selected->snapshot->series->getOwnerUid();

		$replaced = $this->affectedReservations($selected, $scope);
		$replacedIds = array_map(static fn (Reservation $r): int => $r->getId(), $replaced);
		if ($input->reminders === null) {
			// Keep the reminders, also for the new series a split creates.
			$current = $selected->snapshot->series;
			$input = $input->withReminders(new Reminders($current->getReminderStart(), $current->getReminderEnd()));
		}
		$plannedInput = $scope === ChangeScope::This ? $input->withoutRecurrence() : $input;
		$plan = $this->plan($actor, $ownerUid, $plannedInput, $replacedIds, $selected->snapshot->attributes);

		$snapshot = $this->atomic(function () use ($selected, $scope, $replaced, $plannedInput, $plan, $ownerUid): SeriesSnapshot {
			$series = $selected->snapshot->series;
			if ($scope === ChangeScope::All) {
				$series = $this->series->update($this->applySeries($series, $plannedInput, $plan->status));
				$reservations = $this->syncReservations($series, $selected->snapshot->reservations, $plan);
				$this->seriesResources->deleteBySeries($series->getId());
				$this->participants->deleteBySeries($series->getId());
				$this->seriesAccessories->deleteBySeries($series->getId());
				return $this->writeLinksAndPeople($series, $reservations, $plannedInput, $plan);
			}
			foreach ($replaced as $reservation) {
				$this->reservations->delete($reservation);
			}
			if ($scope === ChangeScope::Future) {
				$this->endSeriesBefore($selected, $plan->timeZone);
			}
			return $this->persistNewSeries($ownerUid, $plannedInput, $plan);
		}, $this->db);

		$this->events->dispatchTyped(new ReservationUpdatedEvent($snapshot, $actor->getUID()));
		return $snapshot;
	}

	/**
	 * @throws NotFoundException
	 * @throws ForbiddenException
	 */
	public function delete(IUser $actor, int $reservationId, ChangeScope $scope): void {
		$selected = $this->find($reservationId);
		$this->requireManage($actor, $selected->snapshot);
		$scope = $this->effectiveScope($selected, $scope);
		$deleted = $this->affectedReservations($selected, $scope);

		$this->atomic(function () use ($selected, $scope, $deleted): void {
			$series = $selected->snapshot->series;
			if ($scope === ChangeScope::All) {
				$this->deleteChildren($series->getId());
				$this->series->delete($series);
				return;
			}
			foreach ($deleted as $reservation) {
				$this->reservations->delete($reservation);
			}
			if ($scope === ChangeScope::Future) {
				$this->endSeriesBefore($selected, $this->timeZoneOf($selected->snapshot));
			}
		}, $this->db);

		$snapshot = $selected->snapshot;
		$this->events->dispatchTyped(new ReservationDeletedEvent(
			new SeriesSnapshot($snapshot->series, $deleted, $snapshot->resourceIds, $snapshot->participants, $snapshot->accessories, $snapshot->attributes),
			$actor->getUID(),
		));
	}

	/**
	 * Release an occurrence nobody checked in to; everybody involved is told by the released event.
	 *
	 * @throws NotFoundException
	 */
	public function release(int $reservationId): void {
		$selected = $this->find($reservationId);
		$scope = $this->effectiveScope($selected, ChangeScope::This);
		$released = $this->affectedReservations($selected, $scope);

		$this->atomic(function () use ($selected, $scope, $released): void {
			if ($scope === ChangeScope::All) {
				$this->deleteChildren($selected->snapshot->series->getId());
				$this->series->delete($selected->snapshot->series);
				return;
			}
			foreach ($released as $reservation) {
				$this->reservations->delete($reservation);
			}
		}, $this->db);

		$snapshot = $selected->snapshot;
		$this->events->dispatchTyped(new ReservationReleasedEvent(
			new SeriesSnapshot($snapshot->series, $released, $snapshot->resourceIds, $snapshot->participants, $snapshot->accessories, $snapshot->attributes),
			'',
		));
	}

	/**
	 * Approve a pending series. Only administrators of a booked resource may decide.
	 *
	 * @throws NotFoundException
	 * @throws ForbiddenException
	 * @throws ConflictException if the series is not pending
	 */
	public function approve(IUser $admin, int $reservationId): SeriesSnapshot {
		$snapshot = $this->decide($admin, $reservationId, ReservationStatus::Approved);
		$this->events->dispatchTyped(new ReservationApprovedEvent($snapshot, $admin->getUID()));
		return $snapshot;
	}

	/**
	 * Reject a pending series. The reason is passed on to the notification.
	 *
	 * @throws NotFoundException
	 * @throws ForbiddenException
	 * @throws ConflictException if the series is not pending
	 * @throws ValidationException if the reason is too long
	 */
	public function reject(IUser $admin, int $reservationId, ?string $reason): SeriesSnapshot {
		$input = new InputReader(['reason' => $reason]);
		$reason = $input->optionalString('reason', self::MAX_REASON_LENGTH);
		$input->throwIfInvalid();
		$snapshot = $this->decide($admin, $reservationId, ReservationStatus::Rejected);
		$this->events->dispatchTyped(new ReservationRejectedEvent($snapshot, $admin->getUID(), $reason));
		return $snapshot;
	}

	/**
	 * Pending series on resources the user administers, oldest request first.
	 *
	 * @return list<SeriesSnapshot>
	 */
	public function pendingFor(IUser $admin): array {
		$administered = [];
		foreach ($this->resources->findAll(includeHidden: true) as $resource) {
			if ($this->permissions->isResourceAdmin($admin, $resource)) {
				$administered[] = $resource->getId();
			}
		}
		return array_map(
			fn (ReservationSeries $series): SeriesSnapshot => $this->snapshot($series->getId()),
			$this->series->findByStatusForResources(ReservationStatus::Pending, $administered),
		);
	}

	/**
	 * Administrators of any booked resource may approve or reject.
	 */
	public function canDecide(IUser $user, SeriesSnapshot $snapshot): bool {
		foreach ($this->resources->findByIds($snapshot->resourceIds) as $resource) {
			if ($this->permissions->isResourceAdmin($user, $resource)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @throws NotFoundException
	 * @throws ForbiddenException
	 * @throws ConflictException
	 */
	private function decide(IUser $admin, int $reservationId, ReservationStatus $target): SeriesSnapshot {
		$snapshot = $this->find($reservationId)->snapshot;
		if (!$this->canDecide($admin, $snapshot)) {
			throw new ForbiddenException('Only administrators of the booked resources may approve or reject');
		}
		$series = $snapshot->series;
		if (!$series->getReservationStatus()->canTransitionTo($target)) {
			throw new ConflictException("The reservation is {$series->getReservationStatus()->key()} and cannot be {$target->key()}");
		}
		$series->setReservationStatus($target);
		$series->setUpdatedAt($this->time->getTime());
		$this->series->update($series);
		return new SeriesSnapshot($series, $snapshot->reservations, $snapshot->resourceIds, $snapshot->participants, $snapshot->accessories, $snapshot->attributes);
	}

	/**
	 * Occurrences on the given resources within [start, end), as visible to the user.
	 *
	 * @param list<int> $resourceIds resources the user cannot view are ignored
	 * @return list<OccupancyEntry> ordered by start
	 * @throws ValidationException for an empty or too long range
	 */
	public function occupancy(IUser $user, array $resourceIds, int $start, int $end): array {
		if ($end <= $start || $end - $start > self::MAX_OCCUPANCY_RANGE) {
			throw ValidationException::single('end', self::CODE_INVALID_RANGE, 'The range must be positive and at most 93 days long');
		}
		$visible = [];
		$adminOf = [];
		foreach ($this->resources->findByIds($resourceIds) as $resource) {
			if ($this->permissions->canView($user, $resource)) {
				$visible[] = $resource->getId();
				$adminOf[$resource->getId()] = $this->permissions->isResourceAdmin($user, $resource);
			}
		}

		/** @var array<int, list<ResourceBooking>> $byReservation */
		$byReservation = [];
		foreach ($this->reservations->findBookings($visible, $start, $end, ReservationStatus::visible()) as $booking) {
			$byReservation[$booking->reservationId][] = $booking;
		}
		$seriesIds = array_values(array_unique(array_map(static fn (array $bookings): int => $bookings[0]->seriesId, $byReservation)));
		$seriesById = [];
		foreach ($this->series->findByIds($seriesIds) as $series) {
			$seriesById[$series->getId()] = $series;
		}
		$involved = [];
		foreach ($this->participants->findBySeriesIds($seriesIds) as $participant) {
			if ($participant->getUserId() === $user->getUID()) {
				$involved[$participant->getSeriesId()] = true;
			}
		}

		$entries = [];
		foreach ($byReservation as $reservationId => $bookings) {
			$first = $bookings[0];
			$series = $seriesById[$first->seriesId] ?? null;
			if ($series === null) {
				continue;
			}
			$resourceIdsOfEntry = array_map(static fn (ResourceBooking $b): int => $b->resourceId, $bookings);
			$isOwner = $series->getOwnerUid() === $user->getUID();
			$canEdit = $isOwner || array_filter($resourceIdsOfEntry, static fn (int $id): bool => $adminOf[$id] ?? false) !== [];
			$details = $canEdit || isset($involved[$series->getId()]);
			$entries[] = new OccupancyEntry(
				reservationId: $reservationId,
				seriesId: $series->getId(),
				resourceIds: $resourceIdsOfEntry,
				start: $first->startsAt,
				end: $first->endsAt,
				status: $first->status,
				isRecurring: $series->getRecurrence() !== null,
				reference: $details ? $series->getReference() : null,
				title: $details ? $series->getTitle() : null,
				ownerUid: $details ? $series->getOwnerUid() : null,
				isOwner: $isOwner,
				canEdit: $canEdit,
			);
		}
		usort($entries, static fn (OccupancyEntry $a, OccupancyEntry $b): int => [$a->start, $a->reservationId] <=> [$b->start, $b->reservationId]);
		return $entries;
	}

	/**
	 * Validate references, people and booking rules and determine the status.
	 *
	 * @param list<int> $replacedReservationIds
	 * @param array<int, string> $storedAttributes current custom attribute values of a changed series
	 * @throws ValidationException
	 * @throws RuleViolationException
	 */
	private function plan(IUser $actor, string $ownerUid, ReservationInput $input, array $replacedReservationIds, array $storedAttributes = []): ReservationPlan {
		$resources = $this->loadResources($actor, $input->resourceIds);
		$this->validatePeople($ownerUid, $input);
		$this->validateAccessories($input);
		$isAdmin = array_filter($resources, fn (BookableResource $r): bool => $this->permissions->isResourceAdmin($actor, $r)) !== [];
		$attributes = $this->attributes->validate(AttributeEntity::Reservation, $input->attributes, $isAdmin, $storedAttributes);
		$scheduleId = $resources[0]->getScheduleId();
		$schedule = $this->schedules->find($scheduleId);
		$timeZone = new DateTimeZone($schedule->timeZoneName());

		try {
			$occurrences = $this->expander->expand($input->recurrence, $input->start->setTimezone($timeZone), $input->end->setTimezone($timeZone));
		} catch (InvalidRecurrenceException $e) {
			throw ValidationException::single('recurrence', ReservationInput::CODE_INVALID_RECURRENCE, $e->getMessage());
		}

		$violations = $this->checker->check(
			$actor,
			$this->schedules->layout($scheduleId),
			$timeZone,
			$resources,
			$occurrences,
			$input->participantCount(),
			$replacedReservationIds,
			$input->accessoryQuantities(),
			$ownerUid,
		);
		if ($violations !== []) {
			throw new RuleViolationException($violations);
		}

		$needsApproval = false;
		foreach ($resources as $resource) {
			if ($resource->getRequiresApproval() && !$this->permissions->isResourceAdmin($actor, $resource)) {
				$needsApproval = true;
			}
		}
		return new ReservationPlan($resources, $occurrences, $needsApproval ? ReservationStatus::Pending : ReservationStatus::Approved, $timeZone, $attributes);
	}

	/**
	 * @param non-empty-list<int> $resourceIds
	 * @return non-empty-list<BookableResource>
	 * @throws ValidationException for unknown, invisible or mixed-schedule resources
	 */
	private function loadResources(IUser $actor, array $resourceIds): array {
		$found = [];
		foreach ($this->resources->findByIds($resourceIds) as $resource) {
			if ($this->permissions->canView($actor, $resource)) {
				$found[$resource->getId()] = $resource;
			}
		}
		$errors = new InputReader([]);
		$resources = [];
		foreach ($resourceIds as $index => $id) {
			if (!isset($found[$id])) {
				$errors->error("resourceIds.{$index}", self::CODE_UNKNOWN_RESOURCE, "Resource {$id} does not exist");
				continue;
			}
			$resources[] = $found[$id];
		}
		$errors->throwIfInvalid();
		/** @var non-empty-list<BookableResource> $resources every requested id was found */
		$scheduleIds = array_unique(array_map(static fn (BookableResource $r): int => $r->getScheduleId(), $resources));
		if (count($scheduleIds) > 1) {
			throw ValidationException::single('resourceIds', self::CODE_MIXED_SCHEDULES, 'All resources of a reservation must belong to the same schedule');
		}
		return $resources;
	}

	/**
	 * @throws ValidationException
	 */
	private function validatePeople(string $ownerUid, ReservationInput $input): void {
		$errors = new InputReader([]);
		foreach (['participants' => $input->participants, 'invitees' => $input->invitees] as $field => $userIds) {
			foreach ($userIds as $index => $userId) {
				if ($userId === $ownerUid) {
					$errors->error("{$field}.{$index}", self::CODE_OWNER_AS_PARTICIPANT, 'The owner takes part anyway');
				} elseif (!$this->userManager->userExists($userId)) {
					$errors->error("{$field}.{$index}", self::CODE_UNKNOWN_USER, "Unknown user \"{$userId}\"");
				}
			}
		}
		$errors->throwIfInvalid();
	}

	/**
	 * @throws ValidationException for unknown accessories
	 */
	private function validateAccessories(ReservationInput $input): void {
		$known = array_flip(array_map(static fn (Accessory $a): int => $a->getId(), $this->accessories->findByIds(array_keys($input->accessoryQuantities()))));
		$errors = new InputReader([]);
		foreach ($input->accessories as $index => $accessory) {
			if (!isset($known[$accessory->accessoryId])) {
				$errors->error("accessories.{$index}.id", self::CODE_UNKNOWN_ACCESSORY, "Accessory {$accessory->accessoryId} does not exist");
			}
		}
		$errors->throwIfInvalid();
	}

	private function persistNewSeries(string $ownerUid, ReservationInput $input, ReservationPlan $plan): SeriesSnapshot {
		$series = new ReservationSeries();
		$series->setReference($this->random->generate(self::REFERENCE_LENGTH, ISecureRandom::CHAR_UPPER . ISecureRandom::CHAR_DIGITS));
		$series->setOwnerUid($ownerUid);
		$series->setCreatedAt($this->time->getTime());
		$series = $this->series->insert($this->applySeries($series, $input, $plan->status));
		return $this->writeChildren($series, $input, $plan);
	}

	private function applySeries(ReservationSeries $series, ReservationInput $input, ReservationStatus $status): ReservationSeries {
		$series->setTitle($input->title);
		$series->setDescription($input->description);
		$series->setReservationStatus($status);
		$series->setRecurrence($input->recurrence === null ? null : json_encode($input->recurrence->toArray(), JSON_THROW_ON_ERROR));
		if ($input->reminders !== null) {
			$series->setReminderStart($input->reminders->beforeStart);
			$series->setReminderEnd($input->reminders->beforeEnd);
		}
		$series->setUpdatedAt($this->time->getTime());
		return $series;
	}

	private function writeChildren(ReservationSeries $series, ReservationInput $input, ReservationPlan $plan): SeriesSnapshot {
		return $this->writeLinksAndPeople($series, $this->syncReservations($series, [], $plan), $input, $plan);
	}

	/**
	 * Store the planned occurrences, reusing existing rows in order so their ids stay stable.
	 *
	 * @param list<Reservation> $existing
	 * @return list<Reservation>
	 */
	private function syncReservations(ReservationSeries $series, array $existing, ReservationPlan $plan): array {
		$reservations = [];
		foreach ($plan->occurrences as $index => $occurrence) {
			$reservation = $existing[$index] ?? new Reservation();
			if ($reservation->getStartsAt() !== $occurrence->start->getTimestamp()) {
				// A moved occurrence needs a new check-in.
				$reservation->setCheckedInAt(null);
				$reservation->setCheckedOutAt(null);
			}
			$reservation->setSeriesId($series->getId());
			$reservation->setStartsAt($occurrence->start->getTimestamp());
			$reservation->setEndsAt($occurrence->end->getTimestamp());
			$reservations[] = isset($existing[$index]) ? $this->reservations->update($reservation) : $this->reservations->insert($reservation);
		}
		foreach (array_slice($existing, count($plan->occurrences)) as $leftover) {
			$this->reservations->delete($leftover);
		}
		return $reservations;
	}

	/**
	 * @param list<Reservation> $reservations
	 */
	private function writeLinksAndPeople(ReservationSeries $series, array $reservations, ReservationInput $input, ReservationPlan $plan): SeriesSnapshot {
		foreach ($plan->resources as $resource) {
			$link = new SeriesResource();
			$link->setSeriesId($series->getId());
			$link->setResourceId($resource->getId());
			$this->seriesResources->insert($link);
		}
		$participants = [];
		foreach ([[ParticipantRole::Participant, $input->participants], [ParticipantRole::Invitee, $input->invitees]] as [$role, $userIds]) {
			foreach ($userIds as $userId) {
				$participant = new Participant();
				$participant->setSeriesId($series->getId());
				$participant->setParticipantRole($role);
				$participant->setUserId($userId);
				$participants[] = $this->participants->insert($participant);
			}
		}
		foreach ($input->guests as $guest) {
			$participant = new Participant();
			$participant->setSeriesId($series->getId());
			$participant->setParticipantRole(ParticipantRole::Guest);
			$participant->setEmail($guest->email);
			$participant->setDisplayName($guest->name);
			$participants[] = $this->participants->insert($participant);
		}
		$accessories = [];
		foreach ($input->accessories as $requested) {
			$accessory = new SeriesAccessory();
			$accessory->setSeriesId($series->getId());
			$accessory->setAccessoryId($requested->accessoryId);
			$accessory->setQuantity($requested->quantity);
			$accessories[] = $this->seriesAccessories->insert($accessory);
		}
		usort($accessories, static fn (SeriesAccessory $a, SeriesAccessory $b): int => $a->getAccessoryId() <=> $b->getAccessoryId());
		$this->attributes->store(AttributeEntity::Reservation, $series->getId(), $plan->attributes);
		return new SeriesSnapshot($series, $reservations, array_map(static fn (BookableResource $r): int => $r->getId(), $plan->resources), $participants, $accessories, $plan->attributes);
	}

	private function deleteChildren(int $seriesId): void {
		$this->reservations->deleteBySeries($seriesId);
		$this->seriesResources->deleteBySeries($seriesId);
		$this->participants->deleteBySeries($seriesId);
		$this->seriesAccessories->deleteBySeries($seriesId);
		$this->attributes->forget(AttributeEntity::Reservation, $seriesId);
	}

	/**
	 * Let the series' recurrence end with the occurrence before the selected one.
	 */
	private function endSeriesBefore(SelectedReservation $selected, DateTimeZone $timeZone): void {
		$series = $selected->snapshot->series;
		$recurrence = $series->getRecurrence();
		$previous = $selected->snapshot->reservations[$selected->index - 1] ?? null;
		if ($recurrence === null || $previous === null) {
			return;
		}
		/** @var array<array-key, mixed> $data */
		$data = json_decode($recurrence, true, flags: JSON_THROW_ON_ERROR);
		$lastDay = (new \DateTimeImmutable('@' . $previous->getStartsAt()))->setTimezone($timeZone)->format(self::DATE_FORMAT);
		$series->setRecurrence(json_encode(RecurrenceRule::fromArray($data)->endingOn($lastDay)->toArray(), JSON_THROW_ON_ERROR));
		$series->setUpdatedAt($this->time->getTime());
		$this->series->update($series);
	}

	/**
	 * "this" on a single occurrence and "future" on the first occurrence mean the whole series.
	 */
	private function effectiveScope(SelectedReservation $selected, ChangeScope $scope): ChangeScope {
		if ($scope === ChangeScope::This && count($selected->snapshot->reservations) === 1) {
			return ChangeScope::All;
		}
		if ($scope === ChangeScope::Future && $selected->index === 0) {
			return ChangeScope::All;
		}
		return $scope;
	}

	/**
	 * @return list<Reservation>
	 */
	private function affectedReservations(SelectedReservation $selected, ChangeScope $scope): array {
		return match ($scope) {
			ChangeScope::All => $selected->snapshot->reservations,
			ChangeScope::This => [$selected->reservation],
			ChangeScope::Future => array_slice($selected->snapshot->reservations, $selected->index),
		};
	}

	/**
	 * Time zone of the schedule the series' resources belong to.
	 */
	private function timeZoneOf(SeriesSnapshot $snapshot): DateTimeZone {
		$resource = $this->resources->findByIds($snapshot->resourceIds)[0] ?? null;
		if ($resource === null) {
			return new DateTimeZone(Schedule::DEFAULT_TIMEZONE);
		}
		return new DateTimeZone($this->schedules->find($resource->getScheduleId())->timeZoneName());
	}

	/**
	 * @throws ForbiddenException
	 */
	private function requireManage(IUser $user, SeriesSnapshot $snapshot): void {
		if (!$this->canManage($user, $snapshot)) {
			throw new ForbiddenException('Only the owner or an administrator of the resources may change this reservation');
		}
	}
}
