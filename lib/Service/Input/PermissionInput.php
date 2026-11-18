<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Exception\ValidationException;

/**
 * One validated permission entry: a Nextcloud user or group with an access level.
 */
final readonly class PermissionInput {
	public const MAX_PRINCIPAL_LENGTH = 64;
	public const CODE_DUPLICATE = 'duplicate';

	public function __construct(
		public PrincipalType $type,
		public string $principalId,
		public PermissionLevel $level,
	) {
	}

	/**
	 * Parse a list of entries; every principal may occur only once.
	 *
	 * @param array<array-key, mixed> $data the request body with key "permissions"
	 * @return list<self>
	 * @throws ValidationException listing every invalid entry
	 */
	public static function listFromArray(array $data): array {
		$input = new InputReader($data);
		$entries = [];
		$seen = [];
		foreach ($input->listOfObjects('permissions') as $index => $item) {
			$entry = new InputReader($item, "permissions.{$index}.");
			$type = $entry->requiredEnumKey('type', PrincipalType::class);
			$principalId = $entry->requiredString('id', self::MAX_PRINCIPAL_LENGTH);
			$level = $entry->requiredEnumKey('level', PermissionLevel::class);
			$input->merge($entry);
			if ($type === null || $level === null || $entry->hasErrors()) {
				continue;
			}
			$identity = $type->key() . ':' . $principalId;
			if (isset($seen[$identity])) {
				$input->error("permissions.{$index}", self::CODE_DUPLICATE, "{$identity} is listed more than once");
				continue;
			}
			$seen[$identity] = true;
			$entries[] = new self($type, $principalId, $level);
		}
		$input->throwIfInvalid();
		return $entries;
	}
}
