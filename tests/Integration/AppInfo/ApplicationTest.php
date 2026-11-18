<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\AppInfo;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Controller\PageController;
use OCP\App\IAppManager;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Application::class)]
final class ApplicationTest extends TestCase {
	public function testAppIsInstalledAndEnabled(): void {
		$appManager = Server::get(IAppManager::class);

		self::assertTrue($appManager->isEnabledForAnyone(Application::APP_ID));
	}

	public function testContainerResolvesPageController(): void {
		self::assertInstanceOf(PageController::class, Server::get(PageController::class));
	}
}
