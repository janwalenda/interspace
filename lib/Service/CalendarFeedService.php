<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Calendar\IcsBuilder;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\CalendarToken;
use OCA\Interspace\Db\CalendarTokenMapper;
use OCA\Interspace\Db\Participant;
use OCA\Interspace\Db\ParticipantMapper;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Db\ReservationSeries;
use OCA\Interspace\Db\ReservationSeriesMapper;
use OCA\Interspace\Domain\Enum\CalendarTokenScope;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\InputReader;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;

/**
 * iCalendar export of single reservations and token-protected subscription feeds.
 *
 * Feeds cover the last 30 days and the next 365 days. A user feed contains the reservations a
 * user owns or takes part in; a resource feed contains the occupancy of one resource, with titles
 * only where the token owner may see them.
 */
final class CalendarFeedService {
	public const TOKEN_LENGTH = 32;
	public const PAST_DAYS = 30;
	public const FUTURE_DAYS = 365;
	public const ANONYMOUS_TITLE = 'Reserved';
	private const SECONDS_PER_DAY = 86_400;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly CalendarTokenMapper $tokens,
		private readonly ReservationSeriesMapper $series,
		private readonly ParticipantMapper $participants,
		private readonly ReservationMapper $reservations,
		private readonly BookableResourceMapper $resources,
		private readonly ReservationService $reservationService,
		private readonly PermissionService $permissions,
		private readonly IcsBuilder $ics,
		private readonly IUserManager $userManager,
		private readonly ISecureRandom $random,
		private readonly ITimeFactory $time,
	) {
	}

	/**
	 * A single reservation series as iCalendar data.
	 *
	 * @throws NotFoundException also when the user may not see the reservation
	 */
	public function reservationIcs(IUser $user, int $reservationId): string {
		$snapshot = $this->reservationService->find($reservationId)->snapshot;
		if (!$this->reservationService->canSeeDetails($user, $snapshot)) {
			throw NotFoundException::entity('Reservation', $reservationId);
		}
		return $this->ics->build([$snapshot], $this->resourceNames($snapshot->resourceIds));
	}

	/**
	 * @return list<CalendarToken>
	 */
	public function tokensOf(IUser $user): array {
		return $this->tokens->findByOwner($user->getUID());
	}

	/**
	 * @throws ValidationException if a resource feed lacks a visible resource
	 */
	public function createToken(IUser $user, CalendarTokenScope $scope, ?int $resourceId): CalendarToken {
		if ($scope === CalendarTokenScope::Resource) {
			$resource = $resourceId === null ? null : ($this->resources->findByIds([$resourceId])[0] ?? null);
			if ($resource === null || !$this->permissions->canView($user, $resource)) {
				throw ValidationException::single('resourceId', InputReader::CODE_REQUIRED, 'A resource you can see is required for a resource feed');
			}
		}
		$token = new CalendarToken();
		$token->setToken($this->random->generate(self::TOKEN_LENGTH, ISecureRandom::CHAR_ALPHANUMERIC));
		$token->setOwnerUid($user->getUID());
		$token->setCalendarTokenScope($scope);
		$token->setScopeId($scope === CalendarTokenScope::Resource ? $resourceId : null);
		$token->setCreatedAt($this->time->getTime());
		return $this->tokens->insert($token);
	}

	/**
	 * @throws NotFoundException
	 * @throws ForbiddenException if the token belongs to someone else
	 */
	public function revokeToken(IUser $user, int $tokenId): void {
		try {
			$token = $this->tokens->findById($tokenId);
		} catch (DoesNotExistException) {
			throw NotFoundException::entity('Calendar token', $tokenId);
		}
		if ($token->getOwnerUid() !== $user->getUID()) {
			throw new ForbiddenException('Only the owner may revoke a calendar token');
		}
		$this->tokens->delete($token);
	}

	/**
	 * The feed for a secret token.
	 *
	 * @throws NotFoundException for unknown tokens, deleted owners or resources the owner can no longer see
	 */
	public function feed(string $secret): string {
		try {
			$token = $this->tokens->findByToken($secret);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Unknown calendar feed');
		}
		$owner = $this->userManager->get($token->getOwnerUid());
		if ($owner === null) {
			throw new NotFoundException('Unknown calendar feed');
		}
		$now = $this->time->getTime();
		$from = $now - self::PAST_DAYS * self::SECONDS_PER_DAY;
		$to = $now + self::FUTURE_DAYS * self::SECONDS_PER_DAY;

		if ($token->getCalendarTokenScope() === CalendarTokenScope::User) {
			$snapshots = $this->userSeries($owner, $from, $to);
			return $this->ics->build($snapshots, $this->resourceNames($this->allResourceIds($snapshots)), calendarName: 'Interspace');
		}

		$resourceId = $token->getScopeId() ?? 0;
		$resource = $this->resources->findByIds([$resourceId])[0] ?? null;
		if ($resource === null || !$this->permissions->canView($owner, $resource)) {
			throw new NotFoundException('Unknown calendar feed');
		}
		$snapshots = $this->resourceSeries($owner, $resourceId, $from, $to);
		return $this->ics->build($snapshots, $this->resourceNames([$resourceId]), calendarName: $resource->getName());
	}

	/**
	 * Series the user owns or takes part in, limited to occurrences in the window.
	 *
	 * @return list<SeriesSnapshot>
	 */
	private function userSeries(IUser $user, int $from, int $to): array {
		$seriesIds = array_map(static fn (ReservationSeries $s): int => $s->getId(), $this->series->findByOwner($user->getUID()));
		foreach ($this->participants->findByUser($user->getUID()) as $participant) {
			$seriesIds[] = $participant->getSeriesId();
		}
		$snapshots = [];
		foreach (array_unique($seriesIds) as $seriesId) {
			$snapshot = $this->reservationService->snapshot($seriesId);
			if (in_array($snapshot->series->getReservationStatus(), ReservationStatus::visible(), true)) {
				$snapshots[] = $this->withinWindow($snapshot, $from, $to);
			}
		}
		return array_values(array_filter($snapshots, static fn (SeriesSnapshot $s): bool => $s->reservations !== []));
	}

	/**
	 * Occupancy of a resource; series the owner may not see in detail are anonymized.
	 *
	 * @return list<SeriesSnapshot>
	 */
	private function resourceSeries(IUser $owner, int $resourceId, int $from, int $to): array {
		$seriesIds = [];
		foreach ($this->reservations->findBookings([$resourceId], $from, $to, ReservationStatus::visible()) as $booking) {
			$seriesIds[$booking->seriesId] = true;
		}
		$snapshots = [];
		foreach (array_keys($seriesIds) as $seriesId) {
			$snapshot = $this->withinWindow($this->reservationService->snapshot($seriesId), $from, $to);
			$snapshots[] = $this->reservationService->canSeeDetails($owner, $snapshot) ? $snapshot : $this->anonymized($snapshot);
		}
		return $snapshots;
	}

	private function withinWindow(SeriesSnapshot $snapshot, int $from, int $to): SeriesSnapshot {
		$reservations = array_values(array_filter(
			$snapshot->reservations,
			static fn (Reservation $r): bool => $r->getEndsAt() > $from && $r->getStartsAt() < $to,
		));
		return new SeriesSnapshot($snapshot->series, $reservations, $snapshot->resourceIds, $snapshot->participants);
	}

	/**
	 * A copy without title, description and people; the stored series is not changed.
	 */
	private function anonymized(SeriesSnapshot $snapshot): SeriesSnapshot {
		$original = $snapshot->series;
		$copy = new ReservationSeries();
		$copy->setId($original->getId());
		$copy->setReference($original->getReference());
		$copy->setOwnerUid('');
		$copy->setTitle(self::ANONYMOUS_TITLE);
		$copy->setDescription(null);
		$copy->setReservationStatus($original->getReservationStatus());
		$copy->setUpdatedAt($original->getUpdatedAt());
		/** @var list<Participant> $nobody */
		$nobody = [];
		return new SeriesSnapshot($copy, $snapshot->reservations, $snapshot->resourceIds, $nobody);
	}

	/**
	 * @param list<SeriesSnapshot> $snapshots
	 * @return list<int>
	 */
	private function allResourceIds(array $snapshots): array {
		$ids = [];
		foreach ($snapshots as $snapshot) {
			array_push($ids, ...$snapshot->resourceIds);
		}
		return array_values(array_unique($ids));
	}

	/**
	 * @param list<int> $resourceIds
	 * @return array<int, string>
	 */
	private function resourceNames(array $resourceIds): array {
		$names = [];
		foreach ($this->resources->findByIds($resourceIds) as $resource) {
			$names[$resource->getId()] = $resource->getName();
		}
		return $names;
	}
}
