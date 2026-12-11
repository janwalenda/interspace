<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\BackgroundJob;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Service\WaitlistService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Tells people on the waitlist about free times and removes requests whose time has started, every
 * five minutes. Cancellations are handled right away by the WaitlistListener; this job catches the
 * rest, such as removed blackouts or resources that are available again.
 *
 * @psalm-api registered in appinfo/info.xml
 */
final class NotifyWaitlist extends TimedJob {
	public const INTERVAL = 5 * 60;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly WaitlistService $waitlist,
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
		$told = $this->waitlist->notifyFreed();
		if ($told > 0) {
			$this->logger->debug('Told {count} people on the Interspace waitlist about free times', ['app' => Application::APP_ID, 'count' => $told]);
		}
	}
}
