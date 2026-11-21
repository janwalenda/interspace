<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar\Scheduling;

use DateTimeZone;
use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Calendar\RoomBackend;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\CalendarLink;
use OCA\Interspace\Db\CalendarLinkMapper;
use OCA\Interspace\Db\SeriesAccessory;
use OCA\Interspace\Domain\Enum\ChangeScope;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\RuleViolationException;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Mail\ReservationMailer;
use OCA\Interspace\Service\AccessoryService;
use OCA\Interspace\Service\Input\AccessoryQuantity;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use Sabre\VObject\Component\VCalendar;

/**
 * Turns room invitations from the Calendar app into Interspace reservations, so booking rules,
 * permissions and approval apply to them as well (#51).
 *
 * The organizer becomes the owner of the reservation. Each event and room gets its own series;
 * the CalendarLink remembers which one. If the rules do not allow the booking, the room declines
 * and the organizer gets a mail with the reasons.
 */
final class RoomScheduler {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly RoomBackend $rooms,
		private readonly BookableResourceMapper $resources,
		private readonly ScheduleService $schedules,
		private readonly ReservationService $reservations,
		private readonly AccessoryService $accessories,
		private readonly CalendarLinkMapper $links,
		private readonly InvitationParser $parser,
		private readonly ReservationMailer $mailer,
		private readonly IUserManager $userManager,
		private readonly IFactory $l10nFactory,
		private readonly ITimeFactory $time,
	) {
	}

	/**
	 * Whether a calendar address belongs to an Interspace room.
	 */
	public function isRoom(string $address): bool {
		return $this->rooms->resourceIdOf($address) !== null;
	}

	/**
	 * Book the room for a new or changed event.
	 *
	 * @param string $organizerAddress mailto: URI of the organizer
	 * @param string $roomAddress mailto: URI of the room as the event lists it
	 * @param VCalendar $calendar the iTIP request
	 * @return PartStat the room's answer
	 */
	public function request(string $organizerAddress, string $roomAddress, VCalendar $calendar): PartStat {
		$resourceId = $this->rooms->resourceIdOf($roomAddress);
		$organizer = $this->organizer($organizerAddress);
		if ($resourceId === null || $organizer === null) {
			return PartStat::Declined;
		}
		$resource = $this->resources->findByIds([$resourceId])[0] ?? null;
		$fallbackTitle = $this->l10nFactory->get(Application::APP_ID, $this->l10nFactory->getUserLanguage($organizer))->t('Calendar booking');
		if ($resource === null || $resource->getResourceStatus() === ResourceStatus::Hidden) {
			$this->mailer->calendarDeclined($organizer, $this->parser->titleOf($calendar, $fallbackTitle), $resource?->getName() ?? (string)$resourceId, [new DeclineReason(DeclineReason::UNKNOWN_ROOM)]);
			return PartStat::Declined;
		}

		try {
			$invitation = $this->parser->parse($calendar, $this->timeZone($resource), $fallbackTitle);
		} catch (UnsupportedInvitationException $e) {
			return $this->decline($organizer, $resource, $this->parser->titleOf($calendar, $fallbackTitle), $this->linkFor($calendar, $resourceId), [new DeclineReason($e->reason)]);
		}

		$link = $this->links->findByEvent($invitation->uid, $resourceId);
		try {
			$input = ReservationInput::fromArray($invitation->reservationInput($resourceId));
			$snapshot = $this->book($organizer, $link, $resourceId, $input);
		} catch (RuleViolationException $e) {
			return $this->decline($organizer, $resource, $invitation->title, $link, array_map(DeclineReason::fromViolation(...), $e->violations));
		} catch (ValidationException $e) {
			// Resources the organizer may not even see are reported as unknown references.
			$invisible = array_filter($e->errors, static fn (ValidationError $error): bool => str_starts_with($error->field, 'resourceIds'));
			return $this->decline($organizer, $resource, $invitation->title, $link, [new DeclineReason($invisible === [] ? DeclineReason::INVALID : 'not_permitted')]);
		} catch (ForbiddenException) {
			return $this->decline($organizer, $resource, $invitation->title, $link, [new DeclineReason('not_permitted')]);
		}

		$this->remember($link, $invitation, $resourceId, $snapshot, $organizer, $organizerAddress, $roomAddress);
		return PartStat::of($snapshot->series->getReservationStatus());
	}

	/**
	 * Release the room of a cancelled event, or of an event the room was removed from.
	 *
	 * @param string $roomAddress mailto: URI of the room
	 * @param string $eventUid UID of the event
	 */
	public function cancel(string $roomAddress, string $eventUid): void {
		$resourceId = $this->rooms->resourceIdOf($roomAddress);
		$link = $resourceId === null ? null : $this->links->findByEvent($eventUid, $resourceId);
		if ($link !== null) {
			$this->release($link);
		}
	}

	/**
	 * @throws RuleViolationException
	 * @throws ValidationException
	 * @throws ForbiddenException
	 */
	private function book(IUser $organizer, ?CalendarLink $link, int $resourceId, ReservationInput $input): SeriesSnapshot {
		$first = $link === null ? null : $this->firstReservationId($link->getSeriesId());
		// Calendar events know nothing about accessories: keep those booked in Interspace and add
		// the ones the room requires.
		$booked = $link === null || $first === null ? [] : array_map(
			static fn (SeriesAccessory $a): AccessoryQuantity => new AccessoryQuantity($a->getAccessoryId(), $a->getQuantity()),
			$this->reservations->snapshot($link->getSeriesId())->accessories,
		);
		$input = $input->withAccessories($this->accessories->withRequired($resourceId, $booked));
		return $link === null || $first === null
			? $this->reservations->create($organizer, $input)
			: $this->reservations->update($organizer, $first, ChangeScope::All, $input);
	}

	private function remember(?CalendarLink $link, Invitation $invitation, int $resourceId, SeriesSnapshot $snapshot, IUser $organizer, string $organizerAddress, string $roomAddress): void {
		$isNew = $link === null;
		$link ??= new CalendarLink();
		$link->setEventUid($invitation->uid);
		$link->setResourceId($resourceId);
		$link->setSeriesId($snapshot->series->getId());
		$link->setOrganizerUid($organizer->getUID());
		$link->setOrganizerAddress($organizerAddress);
		$link->setRoomAddress($roomAddress);
		$link->setSequence($invitation->sequence);
		if ($isNew) {
			$link->setCreatedAt($this->time->getTime());
			$this->links->insert($link);
		} else {
			$this->links->update($link);
		}
	}

	/**
	 * Decline the invitation; a reservation booked for an earlier version of the event is cancelled.
	 *
	 * @param list<DeclineReason> $reasons
	 */
	private function decline(IUser $organizer, BookableResource $resource, string $title, ?CalendarLink $link, array $reasons): PartStat {
		if ($link !== null) {
			$this->release($link);
		}
		$this->mailer->calendarDeclined($organizer, $title, $resource->getName(), $reasons);
		return PartStat::Declined;
	}

	/**
	 * Forget the link first, so listeners do not answer the organizer for a change they made themselves.
	 */
	private function release(CalendarLink $link): void {
		$this->links->delete($link);
		$first = $this->firstReservationId($link->getSeriesId());
		$owner = $this->userManager->get($link->getOrganizerUid());
		if ($first === null || $owner === null) {
			return;
		}
		try {
			$this->reservations->delete($owner, $first, ChangeScope::All);
		} catch (NotFoundException|ForbiddenException) {
			// Already gone, or no longer the organizer's to cancel.
		}
	}

	private function linkFor(VCalendar $calendar, int $resourceId): ?CalendarLink {
		$uid = $this->parser->uidOf($calendar);
		return $uid === null ? null : $this->links->findByEvent($uid, $resourceId);
	}

	private function timeZone(BookableResource $resource): DateTimeZone {
		$name = $this->schedules->find($resource->getScheduleId())->getTimezone();
		return new DateTimeZone($name === '' ? 'UTC' : $name);
	}

	private function firstReservationId(int $seriesId): ?int {
		try {
			return ($this->reservations->snapshot($seriesId)->reservations[0] ?? null)?->getId();
		} catch (NotFoundException) {
			return null;
		}
	}

	/**
	 * The Nextcloud user with this address; unknown or ambiguous addresses are refused.
	 */
	private function organizer(string $address): ?IUser {
		$email = str_starts_with(strtolower($address), 'mailto:') ? substr($address, strlen('mailto:')) : $address;
		$users = $this->userManager->getByEmail($email);
		return count($users) === 1 ? $users[0] : null;
	}
}
