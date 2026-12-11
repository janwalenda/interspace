<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\BlackoutTime;
use OCA\Interspace\Db\BlackoutTimeMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Db\ResourceBooking;
use OCA\Interspace\Db\WaitlistRequest;
use OCA\Interspace\Db\WaitlistRequestMapper;
use OCA\Interspace\Domain\Validation\ExistingBlackout;
use OCA\Interspace\Domain\Validation\ExistingBooking;
use OCA\Interspace\Domain\Waitlist\WaitlistMatcher;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Mail\ReservationMailer;
use OCA\Interspace\Service\Input\WaitlistInput;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Waitlist for booked times (#28).
 *
 * People who may book a resource can wait for a booked time of it. As soon as the time is free
 * again, everybody waiting for it gets a mail and their request is removed; whoever books first
 * gets the time. Requests are removed without a mail once their time has started.
 */
final class WaitlistService {
	/** Open requests per user, to keep the checks cheap. */
	public const MAX_PER_USER = 50;
	public const CODE_ALREADY_FREE = 'already_free';
	public const CODE_STARTED = 'already_started';
	public const CODE_FULL = 'waitlist_full';
	private const SECONDS_PER_MINUTE = 60;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly WaitlistRequestMapper $requests,
		private readonly BookableResourceMapper $resources,
		private readonly ReservationMapper $reservations,
		private readonly BlackoutTimeMapper $blackoutTimes,
		private readonly PermissionService $permissions,
		private readonly SettingsService $settings,
		private readonly WaitlistMatcher $matcher,
		private readonly ReservationMailer $mailer,
		private readonly IUserManager $userManager,
		private readonly ITimeFactory $time,
	) {
	}

	/**
	 * Wait for a booked time. Joining twice for the same time returns the existing request.
	 *
	 * @throws NotFoundException if the resource does not exist
	 * @throws ForbiddenException if the user may not book the resource
	 * @throws ValidationException if the time has started or is free, or the user waits for too many times
	 */
	public function join(IUser $user, WaitlistInput $input): WaitlistRequest {
		$resource = $this->resource($input->resourceId);
		if (!$this->permissions->canBook($user, $resource)) {
			throw new ForbiddenException('You may not book this resource');
		}
		$start = $input->start->getTimestamp();
		$end = $input->end->getTimestamp();
		$now = $this->time->getTime();
		if ($this->matcher->isOver($now, $start)) {
			throw ValidationException::single('start', self::CODE_STARTED, 'This time has already started');
		}
		$existing = $this->requests->findSame($user->getUID(), $resource->getId(), $start, $end);
		if ($existing !== null) {
			return $existing;
		}
		if ($this->isFree($resource, $start, $end)) {
			throw ValidationException::single('start', self::CODE_ALREADY_FREE, 'This time is free and can be booked right away');
		}
		if ($this->requests->countByUser($user->getUID()) >= self::MAX_PER_USER) {
			throw ValidationException::single('resourceId', self::CODE_FULL, 'You are already waiting for ' . self::MAX_PER_USER . ' times');
		}

		$request = new WaitlistRequest();
		$request->setUserId($user->getUID());
		$request->setResourceId($resource->getId());
		$request->setStartsAt($start);
		$request->setEndsAt($end);
		$request->setCreatedAt($now);
		return $this->requests->insert($request);
	}

	/**
	 * The user's requests whose time has not started, ordered by start.
	 *
	 * @return list<WaitlistRequest>
	 */
	public function requestsOf(IUser $user): array {
		$now = $this->time->getTime();
		return array_values(array_filter(
			$this->requests->findByUser($user->getUID()),
			fn (WaitlistRequest $request): bool => !$this->matcher->isOver($now, $request->getStartsAt()),
		));
	}

	/**
	 * Stop waiting.
	 *
	 * @throws NotFoundException if the request does not exist or belongs to somebody else
	 */
	public function leave(IUser $user, int $id): void {
		try {
			$request = $this->requests->findById($id);
		} catch (DoesNotExistException) {
			throw NotFoundException::entity('Waitlist request', $id);
		}
		if ($request->getUserId() !== $user->getUID()) {
			throw NotFoundException::entity('Waitlist request', $id);
		}
		$this->requests->deleteRequest($id);
	}

	/**
	 * Tell everybody whose time is free again and remove their requests; remove requests whose time
	 * has started.
	 *
	 * @param list<int>|null $resourceIds only check requests for these resources; null for all
	 * @return int number of people told
	 */
	public function notifyFreed(?array $resourceIds = null): int {
		$this->requests->deleteStartedBefore($this->time->getTime());
		$byResource = [];
		foreach ($this->requests->findForResources($resourceIds) as $request) {
			$byResource[$request->getResourceId()][] = $request;
		}
		$told = 0;
		foreach ($byResource as $resourceId => $requests) {
			$told += $this->notifyFreedOn($resourceId, $requests);
		}
		return $told;
	}

	/**
	 * @param non-empty-list<WaitlistRequest> $requests requests for the resource
	 */
	private function notifyFreedOn(int $resourceId, array $requests): int {
		try {
			$resource = $this->resources->findById($resourceId);
		} catch (DoesNotExistException) {
			$this->requests->deleteByResource($resourceId);
			return 0;
		}
		[$bookings, $blackouts] = $this->occupancy(
			$resource,
			min(array_map(static fn (WaitlistRequest $r): int => $r->getStartsAt(), $requests)),
			max(array_map(static fn (WaitlistRequest $r): int => $r->getEndsAt(), $requests)),
		);
		$bookable = $resource->getResourceStatus()->isBookable();
		$buffer = $resource->getBufferTime() ?? 0;

		$told = 0;
		foreach ($requests as $request) {
			if (!$this->matcher->isFree($resourceId, $request->getStartsAt(), $request->getEndsAt(), $bookable, $buffer, $bookings, $blackouts)) {
				continue;
			}
			// Whoever deletes the request sends the mail, so nobody gets it twice.
			if (!$this->requests->deleteRequest($request->getId())) {
				continue;
			}
			$user = $this->userManager->get($request->getUserId());
			if ($user !== null && $this->permissions->canBook($user, $resource)) {
				$this->mailer->waitlistAvailable($user, $resource, $request->getStartsAt(), $request->getEndsAt());
				$told++;
			}
		}
		return $told;
	}

	private function isFree(BookableResource $resource, int $start, int $end): bool {
		[$bookings, $blackouts] = $this->occupancy($resource, $start, $end);
		return $this->matcher->isFree($resource->getId(), $start, $end, $resource->getResourceStatus()->isBookable(), $resource->getBufferTime() ?? 0, $bookings, $blackouts);
	}

	/**
	 * Blocking bookings (widened by the buffer time) and blackouts of the resource around [start, end).
	 *
	 * @return array{list<ExistingBooking>, list<ExistingBlackout>}
	 */
	private function occupancy(BookableResource $resource, int $start, int $end): array {
		$buffer = ($resource->getBufferTime() ?? 0) * self::SECONDS_PER_MINUTE;
		$bookings = array_map(
			static fn (ResourceBooking $b): ExistingBooking => new ExistingBooking($b->resourceId, $b->startsAt, $b->endsAt),
			$this->reservations->findBookings([$resource->getId()], $start - $buffer, $end + $buffer, $this->settings->blockingStatuses()),
		);
		$blackouts = array_map(
			static fn (BlackoutTime $t): ExistingBlackout => new ExistingBlackout($t->getResourceId(), $t->getStartsAt(), $t->getEndsAt(), ''),
			$this->blackoutTimes->findOverlapping([$resource->getId()], $start, $end),
		);
		return [$bookings, $blackouts];
	}

	/**
	 * @throws NotFoundException
	 */
	private function resource(int $id): BookableResource {
		try {
			return $this->resources->findById($id);
		} catch (DoesNotExistException) {
			throw NotFoundException::entity('Resource', $id);
		}
	}
}
