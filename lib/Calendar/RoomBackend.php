<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar;

use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\PermissionMapper;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Service\PermissionService;
use OCP\Calendar\Room\IBackend;
use OCP\IConfig;

/**
 * Publishes Interspace resources (except hidden ones) as rooms in Nextcloud's room directory, so the
 * Calendar app can suggest them for meetings. Nextcloud syncs the directory hourly; RoomDirectory
 * triggers an immediate sync after changes.
 */
final class RoomBackend implements IBackend {
	public const BACKEND_ID = 'interspace';
	private const EMAIL_LOCAL_PART = 'interspace-room-';
	private const DEFAULT_MAIL_DOMAIN = 'localhost';

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly BookableResourceMapper $resources,
		private readonly PermissionMapper $permissions,
		private readonly IConfig $config,
	) {
	}

	/**
	 * @return list<Room>
	 */
	#[\Override]
	public function getAllRooms(): array {
		return array_map($this->room(...), $this->resources->findAll());
	}

	/**
	 * @return list<string>
	 */
	#[\Override]
	public function listAllRooms(): array {
		return array_map(static fn (BookableResource $r): string => (string)$r->getId(), $this->resources->findAll());
	}

	#[\Override]
	public function getRoom($id): ?Room {
		if (!ctype_digit($id)) {
			return null;
		}
		$resource = $this->resources->findByIds([(int)$id])[0] ?? null;
		return $resource === null || $resource->getResourceStatus() === ResourceStatus::Hidden ? null : $this->room($resource);
	}

	#[\Override]
	public function getBackendIdentifier(): string {
		return self::BACKEND_ID;
	}

	/**
	 * The email address of a resource's room, e.g. interspace-room-12@example.com.
	 */
	public function emailOf(int $resourceId): string {
		return self::EMAIL_LOCAL_PART . $resourceId . '@' . $this->mailDomain();
	}

	/**
	 * The resource a calendar address (email or mailto: URI) belongs to, if it is an Interspace room.
	 */
	public function resourceIdOf(string $address): ?int {
		$email = strtolower(str_starts_with(strtolower($address), 'mailto:') ? substr($address, strlen('mailto:')) : $address);
		$pattern = '/^' . preg_quote(self::EMAIL_LOCAL_PART, '/') . '([1-9]\d{0,17})@' . preg_quote(strtolower($this->mailDomain()), '/') . '$/';
		return preg_match($pattern, $email, $match) === 1 ? (int)$match[1] : null;
	}

	private function mailDomain(): string {
		return $this->config->getSystemValueString('mail_domain', self::DEFAULT_MAIL_DOMAIN);
	}

	private function room(BookableResource $resource): Room {
		$maxParticipants = $resource->getMaxParticipants();
		return new Room(
			backend: $this,
			resourceId: $resource->getId(),
			displayName: $resource->getName(),
			email: $this->emailOf($resource->getId()),
			groupRestrictions: $this->groupRestrictions($resource),
			capacity: $maxParticipants === null ? null : $maxParticipants + 1,
			location: $resource->getLocation(),
		);
	}

	/**
	 * Open resources are visible to everybody. Restricted ones to the groups that have any access;
	 * if only single users have access, Nextcloud administrators keep it visible to admins only.
	 *
	 * @return list<string>
	 */
	private function groupRestrictions(BookableResource $resource): array {
		$entries = $this->permissions->findByResource($resource->getId());
		if ($entries === []) {
			return [];
		}
		$groups = [];
		foreach ($entries as $entry) {
			if ($entry->getPrincipalTypeEnum() === PrincipalType::Group) {
				$groups[] = $entry->getPrincipalId();
			}
		}
		return $groups === [] ? [PermissionService::NEXTCLOUD_ADMIN_GROUP] : array_values(array_unique($groups));
	}
}
