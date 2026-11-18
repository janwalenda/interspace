<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Controller;

use OCA\Interspace\Controller\ResourceCatalogController;
use OCA\Interspace\Controller\ResourceController;
use OCA\Interspace\Db\Schedule;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ResourceController::class)]
#[CoversClass(ResourceCatalogController::class)]
final class ResourceControllerTest extends DatabaseTestCase {
	private static TestUsers $testUsers;
	private static IUser $admin;
	private static IUser $facility;
	private static IUser $staff;
	private static IUser $outsider;

	private ResourceController $controller;
	private Schedule $schedule;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('facility');
		self::$testUsers->group('staff');
		self::$admin = self::$testUsers->user('admin', ['admin']);
		self::$facility = self::$testUsers->user('facility', ['facility']);
		self::$staff = self::$testUsers->user('staff', ['staff']);
		self::$outsider = self::$testUsers->user('outsider');
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->controller = Server::get(ResourceController::class);
		$this->schedule = $this->fixtures->schedule();
		Server::get(PermissionService::class)->setAdminGroups(AdminScope::Schedule, $this->schedule->getId(), [self::$testUsers->groupId('facility')]);
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testScheduleAdminsManageResourcesAndPermissions(): void {
		TestUsers::signIn(self::$facility);
		$created = $this->body($this->controller->create($this->schedule->getId(), 'Room A', bufferTime: 15), Http::STATUS_CREATED);
		self::assertSame('available', $created['status'] ?? null);
		self::assertSame('book', $created['access'] ?? null);
		self::assertTrue($created['isAdmin'] ?? null);
		$id = $this->id($created);

		$updated = $this->body($this->controller->update($id, $this->schedule->getId(), 'Room A+', requiresApproval: true), Http::STATUS_OK);
		self::assertSame('Room A+', $updated['name'] ?? null);
		self::assertTrue($updated['requiresApproval'] ?? null);

		$staffGroup = self::$testUsers->groupId('staff');
		$permissions = $this->body($this->controller->setPermissions($id, [['type' => 'group', 'id' => $staffGroup, 'level' => 'view']]), Http::STATUS_OK);
		self::assertSame([['type' => 'group', 'id' => $staffGroup, 'level' => 'view']], $permissions);
		self::assertSame($permissions, $this->body($this->controller->permissions($id), Http::STATUS_OK));
		$this->body($this->controller->setPermissions($id, [['type' => 'robot', 'id' => 'x', 'level' => 'view']]), Http::STATUS_BAD_REQUEST);

		$this->body($this->controller->destroy($id), Http::STATUS_NO_CONTENT);
		$this->body($this->controller->show($id), Http::STATUS_NOT_FOUND);
	}

	public function testVisibilityAndAccessFollowPermissions(): void {
		$open = $this->fixtures->resource($this->schedule, 'Open');
		$restricted = $this->fixtures->resource($this->schedule, 'Restricted');
		$hidden = $this->fixtures->resource($this->schedule, 'Hidden', ResourceStatus::Hidden);
		TestUsers::signIn(self::$admin);
		$this->body($this->controller->setPermissions($restricted->getId(), [['type' => 'group', 'id' => self::$testUsers->groupId('staff'), 'level' => 'view']]), Http::STATUS_OK);

		TestUsers::signIn(self::$staff);
		$visible = $this->visibleAccess();
		self::assertSame('book', $visible[$open->getId()] ?? null);
		self::assertSame('view', $visible[$restricted->getId()] ?? null);
		self::assertArrayNotHasKey($hidden->getId(), $visible);

		TestUsers::signIn(self::$outsider);
		$visible = $this->visibleAccess();
		self::assertArrayHasKey($open->getId(), $visible);
		self::assertArrayNotHasKey($restricted->getId(), $visible);
		$this->body($this->controller->show($restricted->getId()), Http::STATUS_NOT_FOUND);
		$this->body($this->controller->show($hidden->getId()), Http::STATUS_NOT_FOUND);

		TestUsers::signIn(self::$facility);
		self::assertArrayHasKey($hidden->getId(), $this->visibleAccess());
	}

	public function testNonAdminsCannotChangeResources(): void {
		$resource = $this->fixtures->resource($this->schedule);
		$other = $this->fixtures->schedule('Other');
		TestUsers::signIn(self::$outsider);

		$this->body($this->controller->create($this->schedule->getId(), 'Mine'), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->update($resource->getId(), $this->schedule->getId(), 'Mine'), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->destroy($resource->getId()), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->permissions($resource->getId()), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->setPermissions($resource->getId(), []), Http::STATUS_FORBIDDEN);

		TestUsers::signIn(self::$facility);
		// Moving a resource requires administration of the target schedule as well.
		$this->body($this->controller->update($resource->getId(), $other->getId(), 'Moved'), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->create($this->schedule->getId(), '', minDuration: 0), Http::STATUS_BAD_REQUEST);
		$this->body($this->controller->update(PHP_INT_MAX, $this->schedule->getId(), 'X'), Http::STATUS_NOT_FOUND);
		$this->fixtures->series([$resource], []);
		$this->body($this->controller->destroy($resource->getId()), Http::STATUS_CONFLICT);
	}

	public function testCatalogIsReadableByAllAndManagedByAdmins(): void {
		$catalog = Server::get(ResourceCatalogController::class);
		TestUsers::signIn(self::$admin);
		$type = $this->id($this->body($catalog->createType('Room'), Http::STATUS_CREATED));
		$group = $this->id($this->body($catalog->createGroup('Building'), Http::STATUS_CREATED));
		$sub = $this->id($this->body($catalog->createGroup('Floor', $group), Http::STATUS_CREATED));
		$this->body($catalog->updateType($type, 'Meeting room', 'With screen'), Http::STATUS_OK);
		$this->body($catalog->updateGroup($group, 'Building', $sub), Http::STATUS_BAD_REQUEST);
		$this->body($catalog->destroyGroup($group), Http::STATUS_CONFLICT);

		TestUsers::signIn(self::$outsider);
		self::assertContains($type, array_column($catalog->types()->getData(), 'id'));
		self::assertContains($sub, array_column($catalog->groups()->getData(), 'id'));
		$this->body($catalog->createType('Mine'), Http::STATUS_FORBIDDEN);
		$this->body($catalog->updateType($type, 'Mine'), Http::STATUS_FORBIDDEN);
		$this->body($catalog->destroyType($type), Http::STATUS_FORBIDDEN);
		$this->body($catalog->createGroup('Mine'), Http::STATUS_FORBIDDEN);
		$this->body($catalog->updateGroup($group, 'Mine'), Http::STATUS_FORBIDDEN);
		$this->body($catalog->destroyGroup($group), Http::STATUS_FORBIDDEN);

		TestUsers::signIn(self::$admin);
		$this->body($catalog->destroyGroup($sub), Http::STATUS_NO_CONTENT);
		$this->body($catalog->destroyType($type), Http::STATUS_NO_CONTENT);
		$this->body($catalog->destroyType($type), Http::STATUS_NOT_FOUND);
		$this->body($catalog->updateGroup($sub, 'Gone'), Http::STATUS_NOT_FOUND);
		$this->body($catalog->createType(''), Http::STATUS_BAD_REQUEST);
	}

	/**
	 * @return array<int, string|null> access level per visible resource id
	 */
	private function visibleAccess(): array {
		$body = $this->body($this->controller->index(), Http::STATUS_OK);
		$access = [];
		foreach ($body as $resource) {
			self::assertIsArray($resource);
			$id = $resource['id'] ?? null;
			$level = $resource['access'] ?? null;
			self::assertIsInt($id);
			self::assertTrue($level === null || is_string($level));
			$access[$id] = $level;
		}
		return $access;
	}

	/**
	 * @param DataResponse<Http::STATUS_*, array<array-key, mixed>, array<string, mixed>> $response
	 * @return array<array-key, mixed>
	 */
	private function body(DataResponse $response, int $expectedStatus): array {
		self::assertSame($expectedStatus, $response->getStatus());
		return $response->getData();
	}

	/**
	 * @param array<array-key, mixed> $body
	 */
	private function id(array $body): int {
		$id = $body['id'] ?? null;
		self::assertIsInt($id);
		return $id;
	}
}
