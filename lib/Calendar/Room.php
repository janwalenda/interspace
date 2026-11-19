<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar;

use OCP\Calendar\IMetadataProvider;
use OCP\Calendar\Room\IBackend;
use OCP\Calendar\Room\IRoom;
use OCP\Calendar\Room\IRoomMetadata;

/**
 * An Interspace resource as seen by Nextcloud's room directory.
 */
final readonly class Room implements IRoom, IRoomMetadata, IMetadataProvider {
	public const TYPE_MEETING_ROOM = 'meeting-room';

	/**
	 * @param list<string> $groupRestrictions groups that may see the room; empty for everybody
	 * @param int|null $capacity seats including the owner
	 */
	public function __construct(
		private IBackend $backend,
		private int $resourceId,
		private string $displayName,
		private string $email,
		private array $groupRestrictions,
		private ?int $capacity,
		private ?string $location,
	) {
	}

	#[\Override]
	public function getId(): string {
		return (string)$this->resourceId;
	}

	#[\Override]
	public function getDisplayName(): string {
		return $this->displayName;
	}

	#[\Override]
	public function getGroupRestrictions(): array {
		return $this->groupRestrictions;
	}

	#[\Override]
	public function getEMail(): string {
		return $this->email;
	}

	#[\Override]
	public function getBackend(): IBackend {
		return $this->backend;
	}

	/**
	 * @return list<string>
	 */
	#[\Override]
	public function getAllAvailableMetadataKeys(): array {
		return array_keys($this->metadata());
	}

	#[\Override]
	public function hasMetadataForKey(string $key): bool {
		return array_key_exists($key, $this->metadata());
	}

	#[\Override]
	public function getMetadataForKey(string $key): ?string {
		return $this->metadata()[$key] ?? null;
	}

	/**
	 * @return array<string, string>
	 */
	private function metadata(): array {
		$metadata = [self::ROOM_TYPE => self::TYPE_MEETING_ROOM];
		if ($this->capacity !== null) {
			$metadata[self::CAPACITY] = (string)$this->capacity;
		}
		if ($this->location !== null) {
			$metadata[self::BUILDING_ADDRESS] = $this->location;
		}
		return $metadata;
	}
}
