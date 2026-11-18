<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCP\IAppConfig;

/**
 * App-wide settings stored in Nextcloud's app config.
 */
final class SettingsService {
	public const KEY_PENDING_BLOCKS_SLOTS = 'pending_blocks_slots';
	public const DEFAULT_PENDING_BLOCKS_SLOTS = true;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}

	/**
	 * Whether reservations waiting for approval block their time for other bookings.
	 */
	public function pendingBlocksSlots(): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, self::KEY_PENDING_BLOCKS_SLOTS, self::DEFAULT_PENDING_BLOCKS_SLOTS);
	}

	public function setPendingBlocksSlots(bool $blocks): void {
		$this->appConfig->setValueBool(Application::APP_ID, self::KEY_PENDING_BLOCKS_SLOTS, $blocks);
	}

	/**
	 * @return list<ReservationStatus>
	 */
	public function blockingStatuses(): array {
		return ReservationStatus::blocking($this->pendingBlocksSlots());
	}
}
