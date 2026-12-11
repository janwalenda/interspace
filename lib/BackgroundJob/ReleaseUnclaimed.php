<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\BackgroundJob;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Service\CheckInService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Releases reservations nobody checked in to, every five minutes.
 *
 * @psalm-api registered in appinfo/info.xml
 */
final class ReleaseUnclaimed extends TimedJob {
	public const INTERVAL = 5 * 60;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly CheckInService $checkIns,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(self::INTERVAL);
		$this->setTimeSensitivity(IJob::TIME_SENSITIVE);
	}

	/**
	 * @param mixed $argument unused
	 */
	#[\Override]
	protected function run($argument): void {
		$released = $this->checkIns->releaseDue();
		if ($released > 0) {
			$this->logger->info('Released {count} Interspace reservations nobody checked in to', ['app' => Application::APP_ID, 'count' => $released]);
		}
	}
}
