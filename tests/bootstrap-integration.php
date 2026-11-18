<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use OCA\Interspace\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\Server;

// Integration tests run inside a Nextcloud installation. The app is expected at
// <nextcloud>/apps/interspace or <nextcloud>/custom_apps/interspace; override with NEXTCLOUD_ROOT.
$configuredRoot = getenv('NEXTCLOUD_ROOT');
$nextcloudRoot = is_string($configuredRoot) && $configuredRoot !== '' ? $configuredRoot : dirname(__DIR__, 3);
$baseFile = $nextcloudRoot . '/lib/base.php';
if (!is_file($baseFile)) {
	fwrite(STDERR, "Nextcloud not found at {$nextcloudRoot}. Set NEXTCLOUD_ROOT.\n");
	exit(1);
}

// Load the dev autoloader first: the server's autoloader is registered afterwards with
// higher priority, so the real OCP classes win over the nextcloud/ocp stubs.
require_once __DIR__ . '/../vendor/autoload.php';
require_once $baseFile;

Server::get(IAppManager::class)->loadApp(Application::APP_ID);
