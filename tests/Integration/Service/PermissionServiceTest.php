<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\Permission;
use OCA\Interspace\Db\PermissionMapper;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PermissionService::class)]
final class PermissionServiceTest extends DatabaseTestCase {
	private static TestUsers $testUsers;
	private static IUser $plain;
	private static IUser $staff;
	private static IUser $ncAdmin;
	private static IUser $appAdmin;
	private static IUser $facility;

	private PermissionService $service;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('staff');
		self::$testUsers->group('app-admins');
		self::$testUsers->group('facility');
		self::$plain = self::$testUsers->user('plain');
		self::$staff = self::$testUsers->user('staff', ['staff']);
		self::$ncAdmin = self::$testUsers->user('nc-admin', ['admin']);
		self::$appAdmin = self::$testUsers->user('app-admin', ['app-admins']);
		self::$facility = self::$testUsers->user('facility', ['facility', 'staff']);
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->service = Server::get(PermissionService::class);
	}

	public function testAppAdminsAreNextcloudAdminsAndAssignedGroups(): void {
		self::assertTrue($this->service->isAppAdmin(self::$ncAdmin));
		self::assertFalse($this->service->isAppAdmin(self::$appAdmin));

		$this->service->setAdminGroups(AdminScope::App, null, [self::$testUsers->groupId('app-admins')]);

		self::assertTrue($this->service->isAppAdmin(self::$appAdmin));
		self::assertFalse($this->service->isAppAdmin(self::$plain));
	}

	public function testScheduleAdminsAdministerTheirScheduleAndItsResources(): void {
		$schedule = $this->fixtures->schedule();
		$other = $this->fixtures->schedule('Other');
		$resource = $this->fixtures->resource($schedule);
		$foreign = $this->fixtures->resource($other);
		$this->service->setAdminGroups(AdminScope::Schedule, $schedule->getId(), [self::$testUsers->groupId('facility')]);

		self::assertTrue($this->service->isScheduleAdmin(self::$facility, $schedule->getId()));
		self::assertFalse($this->service->isScheduleAdmin(self::$facility, $other->getId()));
		self::assertTrue($this->service->isResourceAdmin(self::$facility, $resource));
		self::assertFalse($this->service->isResourceAdmin(self::$facility, $foreign));
		self::assertFalse($this->service->isAppAdmin(self::$facility));
		self::assertTrue($this->service->isScheduleAdmin(self::$ncAdmin, $other->getId()));
	}

	public function testResourceAdminsAdministerOnlyTheirResource(): void {
		$schedule = $this->fixtures->schedule();
		$resource = $this->fixtures->resource($schedule, 'Projector');
		$sibling = $this->fixtures->resource($schedule, 'Screen');
		$this->service->setAdminGroups(AdminScope::Resource, $resource->getId(), [self::$testUsers->groupId('facility')]);

		self::assertTrue($this->service->isResourceAdmin(self::$facility, $resource));
		self::assertFalse($this->service->isResourceAdmin(self::$facility, $sibling));
		self::assertFalse($this->service->isScheduleAdmin(self::$facility, $schedule->getId()));
	}

	public function testResourcesWithoutPermissionEntriesAreOpenToEveryone(): void {
		$resource = $this->fixtures->resource($this->fixtures->schedule());

		self::assertSame(PermissionLevel::Book, $this->service->accessLevel(self::$plain, $resource));
		self::assertTrue($this->service->canBook(self::$plain, $resource));
	}

	public function testPermissionEntriesRestrictAccessToListedPrincipals(): void {
		$resource = $this->fixtures->resource($this->fixtures->schedule());
		$this->permission($resource, PrincipalType::Group, self::$testUsers->groupId('staff'), PermissionLevel::View);
		$this->permission($resource, PrincipalType::User, self::$facility->getUID(), PermissionLevel::Book);

		self::assertNull($this->service->accessLevel(self::$plain, $resource));
		self::assertFalse($this->service->canView(self::$plain, $resource));
		self::assertSame(PermissionLevel::View, $this->service->accessLevel(self::$staff, $resource));
		self::assertTrue($this->service->canView(self::$staff, $resource));
		self::assertFalse($this->service->canBook(self::$staff, $resource));
		// The highest of direct and group permissions wins.
		self::assertSame(PermissionLevel::Book, $this->service->accessLevel(self::$facility, $resource));
		self::assertSame(PermissionLevel::Book, $this->service->accessLevel(self::$ncAdmin, $resource));
	}

	public function testHiddenResourcesAreOnlyAccessibleToAdmins(): void {
		$resource = $this->fixtures->resource($this->fixtures->schedule(), 'Secret', ResourceStatus::Hidden);

		self::assertNull($this->service->accessLevel(self::$plain, $resource));
		self::assertSame(PermissionLevel::Book, $this->service->accessLevel(self::$ncAdmin, $resource));
	}

	public function testRequireMethodsThrowForUnauthorizedUsers(): void {
		$resource = $this->fixtures->resource($this->fixtures->schedule());

		$this->service->requireAppAdmin(self::$ncAdmin);
		$this->service->requireScheduleAdmin(self::$ncAdmin, $resource->getScheduleId());
		$this->service->requireResourceAdmin(self::$ncAdmin, $resource);

		self::assertForbidden(fn (): mixed => $this->service->requireAppAdmin(self::$plain));
		self::assertForbidden(fn (): mixed => $this->service->requireScheduleAdmin(self::$plain, $resource->getScheduleId()));
		self::assertForbidden(fn (): mixed => $this->service->requireResourceAdmin(self::$plain, $resource));
	}

	public function testSetAdminGroupsReplacesAndDeduplicates(): void {
		$staff = self::$testUsers->groupId('staff');
		$facility = self::$testUsers->groupId('facility');
		$this->service->setAdminGroups(AdminScope::App, null, [$staff]);

		$assignments = $this->service->setAdminGroups(AdminScope::App, 42, [$facility, $facility]);

		self::assertSame([$facility], array_map(static fn ($a): string => $a->getGroupId(), $assignments));
		self::assertNull($assignments[0]->getScopeId());
		self::assertSame([$facility], array_map(static fn ($a): string => $a->getGroupId(), $this->service->adminAssignments(AdminScope::App)));
	}

	public function testSetAdminGroupsValidatesGroupsAndScopeId(): void {
		try {
			$this->service->setAdminGroups(AdminScope::Schedule, null, ['does-not-exist-' . bin2hex(random_bytes(3))]);
			self::fail('Invalid admin groups were accepted');
		} catch (ValidationException $e) {
			self::assertSame(
				[['scopeId', 'required'], ['groups.0', PermissionService::CODE_UNKNOWN_GROUP]],
				array_map(static fn (ValidationError $error): array => [$error->field, $error->code], $e->errors),
			);
		}
	}

	/**
	 * @param callable(): mixed $call
	 */
	private static function assertForbidden(callable $call): void {
		try {
			$call();
		} catch (ForbiddenException $e) {
			self::assertNotSame('', $e->getMessage());
			return;
		}
		self::fail('Expected ForbiddenException');
	}

	private function permission(BookableResource $resource, PrincipalType $type, string $principalId, PermissionLevel $level): void {
		$permission = new Permission();
		$permission->setResourceId($resource->getId());
		$permission->setPrincipalTypeEnum($type);
		$permission->setPrincipalId($principalId);
		$permission->setPermissionLevel($level);
		Server::get(PermissionMapper::class)->insert($permission);
	}
}
