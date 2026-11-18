<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Controller;

use OCA\Interspace\Controller\AccessController;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Http;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AccessController::class)]
final class AccessControllerTest extends DatabaseTestCase {
	private static TestUsers $testUsers;
	private static IUser $admin;
	private static IUser $plain;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('team');
		self::$admin = self::$testUsers->user('admin', ['admin']);
		self::$plain = self::$testUsers->user('plain', ['team']);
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

	public function testMeDescribesTheSignedInUser(): void {
		TestUsers::signIn(self::$plain);
		$response = $this->controller()->me();
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['userId' => self::$plain->getUID(), 'isAppAdmin' => false], $response->getData());

		TestUsers::signIn(self::$admin);
		self::assertSame(['userId' => self::$admin->getUID(), 'isAppAdmin' => true], $this->controller()->me()->getData());

		TestUsers::signIn(null);
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->me()->getStatus());
	}

	public function testAdminsManageAdminGroups(): void {
		TestUsers::signIn(self::$admin);
		$team = self::$testUsers->groupId('team');

		$set = $this->controller(['scopeId' => 5])->setAdminGroups('schedule', [$team], 5);
		self::assertSame(Http::STATUS_OK, $set->getStatus());
		self::assertSame(['scope' => 'schedule', 'scopeId' => 5, 'groups' => [$team]], $set->getData());

		self::assertSame(['scope' => 'schedule', 'scopeId' => 5, 'groups' => [$team]], $this->controller(['scopeId' => 5])->adminGroups('schedule', 5)->getData());
		self::assertSame(['scope' => 'app', 'scopeId' => null, 'groups' => []], $this->controller()->adminGroups('app')->getData());
	}

	public function testAdminGroupErrors(): void {
		TestUsers::signIn(self::$admin);
		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->adminGroups('building')->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->adminGroups('resource')->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->setAdminGroups('app', ['no-such-group-' . bin2hex(random_bytes(3))])->getStatus());

		TestUsers::signIn(self::$plain);
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->adminGroups('app')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->setAdminGroups('app', [])->getStatus());
	}

	/**
	 * @param array<string, mixed> $params request parameters seen by the controller
	 */
	private function controller(array $params = []): AccessController {
		$request = $this->createStub(\OCP\IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default);
		return new AccessController($request, Server::get(\OCA\Interspace\Service\PermissionService::class), Server::get(\OCA\Interspace\Service\UserContext::class));
	}
}
