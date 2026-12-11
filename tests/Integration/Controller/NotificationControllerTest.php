<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Controller;

use OCA\Interspace\Controller\NotificationController;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Http;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(NotificationController::class)]
final class NotificationControllerTest extends DatabaseTestCase {
	private static TestUsers $testUsers;
	private static IUser $alice;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$alice = self::$testUsers->user('alice');
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testUsersManageTheirMailPreferences(): void {
		$controller = Server::get(NotificationController::class);
		TestUsers::signIn(self::$alice);

		$defaults = $controller->show()->getData();
		self::assertSame(['created', 'invitation', 'approval_request', 'updated', 'deleted', 'approved', 'rejected', 'reminder_start', 'reminder_end', 'released', 'waitlist_available'], array_keys($defaults));
		self::assertNotContains(false, $defaults);

		$updated = $controller->update(['invitation' => false, 'updated' => false]);
		self::assertSame(Http::STATUS_OK, $updated->getStatus());
		self::assertFalse($updated->getData()['invitation'] ?? null);
		self::assertFalse($controller->show()->getData()['updated'] ?? null);
		self::assertTrue($controller->show()->getData()['created'] ?? null);

		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->update(['newsletter' => true])->getStatus());
		/** @psalm-suppress InvalidArgument deliberately invalid client input */
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->update(['created' => 'no'])->getStatus());
		self::assertSame(Http::STATUS_OK, $controller->update(['invitation' => true, 'updated' => true])->getStatus());

		TestUsers::signIn(null);
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->show()->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->update([])->getStatus());
	}
}
