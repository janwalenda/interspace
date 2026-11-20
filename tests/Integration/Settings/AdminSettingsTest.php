<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Settings;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Settings\Admin;
use OCA\Interspace\Settings\AdminSection;
use OCP\Server;
use OCP\Settings\IIconSection;
use OCP\Settings\IManager;
use OCP\Settings\ISettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Admin::class)]
#[CoversClass(AdminSection::class)]
final class AdminSettingsTest extends TestCase {
	public function testSectionAndPageAreRegistered(): void {
		$settings = Server::get(IManager::class);

		$sections = array_merge(...array_values($settings->getAdminSections()));
		$ours = array_values(array_filter($sections, static fn (IIconSection $section): bool => $section->getID() === Application::APP_ID));
		self::assertCount(1, $ours);
		self::assertInstanceOf(AdminSection::class, $ours[0]);
		self::assertSame('Interspace', $ours[0]->getName());
		self::assertStringEndsWith('/interspace/img/app-dark.svg', $ours[0]->getIcon());

		$pages = array_merge(...array_values($settings->getAdminSettings(Application::APP_ID)));
		self::assertSame([Admin::class], array_map(static fn (ISettings $page): string => $page::class, $pages));
	}

	public function testPageLoadsTheAdminBundle(): void {
		$admin = Server::get(Admin::class);

		self::assertSame(Application::APP_ID, $admin->getSection());
		self::assertSame('Interspace', $admin->getName());
		self::assertSame([], $admin->getAuthorizedAppConfig());
		self::assertGreaterThan(0, $admin->getPriority());
		self::assertStringContainsString('<div id="interspace-admin"></div>', $admin->getForm()->render());
	}
}
