<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Controller;

use OCA\Interspace\Controller\AccessController;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Service\PermissionService;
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
	private static IUser $districtAdmin;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('team');
		self::$admin = self::$testUsers->user('admin', ['admin']);
		self::$plain = self::$testUsers->user('plain', ['team']);
		self::$districtAdmin = self::$testUsers->user('district');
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
		self::assertSame([
			'userId' => self::$plain->getUID(),
			'isAppAdmin' => false,
			'canManage' => false,
			'areas' => [],
			'schedules' => [],
			'resources' => [],
		], $response->getData());

		TestUsers::signIn(self::$admin);
		$data = $this->controller()->me()->getData();
		self::assertTrue($data['isAppAdmin'] ?? null);
		self::assertTrue($data['canManage'] ?? null);

		TestUsers::signIn(null);
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->me()->getStatus());
	}

	public function testMeListsWhatAnAreaAdministratorAdministers(): void {
		$state = $this->fixtures->area('State');
		$district = $this->fixtures->area('District', $state);
		$sibling = $this->fixtures->area('Sibling', $state);
		$inDistrict = $this->fixtures->schedule('District office', $district);
		$this->fixtures->schedule('Sibling office', $sibling);
		$elsewhere = $this->fixtures->schedule('Elsewhere');
		$room = $this->fixtures->resource($elsewhere);
		$permissions = Server::get(PermissionService::class);
		$permissions->setAdmins(AdminScope::Area, $district->getId(), [], [self::$districtAdmin->getUID()]);
		$permissions->setAdmins(AdminScope::Resource, $room->getId(), [], [self::$districtAdmin->getUID()]);

		TestUsers::signIn(self::$districtAdmin);
		self::assertSame([
			'userId' => self::$districtAdmin->getUID(),
			'isAppAdmin' => false,
			'canManage' => true,
			'areas' => [$district->getId()],
			'schedules' => [$inDistrict->getId()],
			'resources' => [$room->getId()],
		], $this->controller()->me()->getData());
	}

	public function testAdminsManageAdministrators(): void {
		TestUsers::signIn(self::$admin);
		$team = self::$testUsers->groupId('team');

		$set = $this->controller()->setAdmins('schedule', [$team], 5, [self::$plain->getUID()]);
		self::assertSame(Http::STATUS_OK, $set->getStatus());
		$expected = [
			'scope' => 'schedule',
			'scopeId' => 5,
			'groups' => [$team],
			'users' => [['id' => self::$plain->getUID(), 'displayName' => self::$plain->getDisplayName()]],
		];
		self::assertSame($expected, $set->getData());
		self::assertSame($expected, $this->controller()->admins('schedule', 5)->getData());
		self::assertSame(['scope' => 'app', 'scopeId' => null, 'groups' => [], 'users' => []], $this->controller()->admins('app')->getData());
	}

	public function testAreaAdministratorsManageAdministratorsOfTheirAreaAndBelowOnly(): void {
		$state = $this->fixtures->area('State');
		$district = $this->fixtures->area('District', $state);
		$sibling = $this->fixtures->area('Sibling', $state);
		$office = $this->fixtures->schedule('Office', $district);
		Server::get(PermissionService::class)->setAdmins(AdminScope::Area, $district->getId(), [], [self::$districtAdmin->getUID()]);
		TestUsers::signIn(self::$districtAdmin);
		$team = self::$testUsers->groupId('team');

		self::assertSame(Http::STATUS_OK, $this->controller()->setAdmins('area', [$team], $district->getId(), [self::$districtAdmin->getUID()])->getStatus());
		self::assertSame(Http::STATUS_OK, $this->controller()->setAdmins('schedule', [$team], $office->getId())->getStatus());
		self::assertSame(Http::STATUS_OK, $this->controller()->admins('schedule', $office->getId())->getStatus());

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->setAdmins('area', [$team], $sibling->getId())->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->setAdmins('area', [$team], $state->getId())->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->admins('app')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->setAdmins('app', [$team])->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->admins('resource', PHP_INT_MAX)->getStatus());
	}

	public function testAdminErrors(): void {
		TestUsers::signIn(self::$admin);
		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->admins('building')->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->admins('resource')->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->setAdmins('app', ['no-such-group-' . bin2hex(random_bytes(3))])->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->setAdmins('app', [], null, ['no-such-user-' . bin2hex(random_bytes(3))])->getStatus());

		TestUsers::signIn(self::$plain);
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->admins('app')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->setAdmins('app', [])->getStatus());

		TestUsers::signIn(null);
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->admins('app')->getStatus());
	}

	private function controller(): AccessController {
		return Server::get(AccessController::class);
	}
}
