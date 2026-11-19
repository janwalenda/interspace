<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar;

use OCA\Interspace\AppInfo\Application;
use OCP\Calendar\Room\IManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Pushes resource changes into Nextcloud's room directory right away instead of waiting for the
 * hourly sync job. Failures are logged; the hourly job catches up.
 */
final class RoomDirectory {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly IManager $rooms,
		private readonly LoggerInterface $logger,
	) {
	}

	public function refresh(): void {
		try {
			$this->rooms->update();
		} catch (Throwable $e) {
			$this->logger->warning('Could not sync Interspace rooms into the Nextcloud room directory', ['app' => Application::APP_ID, 'exception' => $e]);
		}
	}
}
