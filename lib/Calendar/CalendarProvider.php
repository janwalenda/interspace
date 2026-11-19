<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar;

use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCP\Calendar\ICalendarProvider;
use OCP\IUserManager;

/**
 * Shows Interspace in Nextcloud's calendars:
 * - every user gets a read-only calendar "Interspace" with the reservations they own or take part in
 * - every room principal of an Interspace resource gets its anonymized occupancy, so Nextcloud
 *   sees the room as busy (free/busy) when scheduling meetings
 */
final class CalendarProvider implements ICalendarProvider {
	public const USER_CALENDAR_URI = 'reservations';
	public const ROOM_CALENDAR_URI = 'occupancy';
	private const USER_PRINCIPAL_PREFIX = 'principals/users/';
	private const ROOM_PRINCIPAL_PREFIX = 'principals/calendar-rooms/' . RoomBackend::BACKEND_ID . '-';

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly CalendarData $data,
		private readonly IcsBuilder $ics,
		private readonly BookableResourceMapper $resources,
		private readonly IUserManager $userManager,
	) {
	}

	/**
	 * @param array<array-key, mixed> $calendarUris
	 * @return list<ReservationCalendar>
	 */
	#[\Override]
	public function getCalendars(string $principalUri, array $calendarUris = []): array {
		if (str_starts_with($principalUri, self::USER_PRINCIPAL_PREFIX)) {
			return $this->wanted(self::USER_CALENDAR_URI, $calendarUris) ? $this->userCalendar(substr($principalUri, strlen(self::USER_PRINCIPAL_PREFIX))) : [];
		}
		if (str_starts_with($principalUri, self::ROOM_PRINCIPAL_PREFIX)) {
			$resourceId = substr($principalUri, strlen(self::ROOM_PRINCIPAL_PREFIX));
			return $this->wanted(self::ROOM_CALENDAR_URI, $calendarUris) && ctype_digit($resourceId) ? $this->roomCalendar((int)$resourceId) : [];
		}
		return [];
	}

	/**
	 * @return list<ReservationCalendar>
	 */
	private function userCalendar(string $userId): array {
		$user = $this->userManager->get($userId);
		if ($user === null) {
			return [];
		}
		return [new ReservationCalendar(self::USER_CALENDAR_URI, 'Interspace', null, new UserCalendarSource($this->data, $user), $this->data, $this->ics)];
	}

	/**
	 * @return list<ReservationCalendar>
	 */
	private function roomCalendar(int $resourceId): array {
		$resource = $this->resources->findByIds([$resourceId])[0] ?? null;
		if ($resource === null || $resource->getResourceStatus() === ResourceStatus::Hidden) {
			return [];
		}
		return [new ReservationCalendar(self::ROOM_CALENDAR_URI, $resource->getName(), $resource->getColor(), new ResourceCalendarSource($this->data, $resourceId), $this->data, $this->ics)];
	}

	/**
	 * @param array<array-key, mixed> $calendarUris
	 */
	private function wanted(string $uri, array $calendarUris): bool {
		return $calendarUris === [] || in_array($uri, $calendarUris, true);
	}
}
