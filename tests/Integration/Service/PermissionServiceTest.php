<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\Db\AdminAssignment;
use OCA\Interspace\Db\AdminAssignmentMapper;
use OCA\Interspace\Db\AreaMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\Permission;
use OCA\Interspace\Db\PermissionMapper;
use OCA\Interspace\Db\ScheduleMapper;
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
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;

#[CoversClass(PermissionService::class)]
#[UsesClass(\OCA\Interspace\Domain\Access\AdminGrants::class)]
#[UsesClass(\OCA\Interspace\Domain\Area\AreaTree::class)]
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

		$this->service->setAdmins(AdminScope::App, null, [self::$testUsers->groupId('app-admins')]);

		self::assertTrue($this->service->isAppAdmin(self::$appAdmin));
		self::assertFalse($this->service->isAppAdmin(self::$plain));
	}

	public function testScheduleAdminsAdministerTheirScheduleAndItsResources(): void {
		$schedule = $this->fixtures->schedule();
		$other = $this->fixtures->schedule('Other');
		$resource = $this->fixtures->resource($schedule);
		$foreign = $this->fixtures->resource($other);
		$this->service->setAdmins(AdminScope::Schedule, $schedule->getId(), [self::$testUsers->groupId('facility')]);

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
		$this->service->setAdmins(AdminScope::Resource, $resource->getId(), [self::$testUsers->groupId('facility')]);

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

	public function testSetAdminsReplacesAndDeduplicates(): void {
		$staff = self::$testUsers->groupId('staff');
		$facility = self::$testUsers->groupId('facility');
		$this->service->setAdmins(AdminScope::App, null, [$staff], [self::$plain->getUID()]);

		$assignments = $this->service->setAdmins(AdminScope::App, 42, [$facility, $facility], [self::$staff->getUID(), self::$staff->getUID()]);

		$principals = static fn (array $assignments): array => array_map(static fn (AdminAssignment $a): string => $a->getPrincipalTypeEnum()->key() . ':' . $a->getPrincipalId(), $assignments);
		self::assertSame(["group:{$facility}", 'user:' . self::$staff->getUID()], $principals($assignments));
		self::assertNull($assignments[0]->getScopeId());
		self::assertSame(["group:{$facility}", 'user:' . self::$staff->getUID()], $principals($this->service->adminAssignments(AdminScope::App)));
	}

	public function testSetAdminsValidatesGroupsUsersAndScopeId(): void {
		try {
			$this->service->setAdmins(AdminScope::Schedule, null, ['does-not-exist-' . bin2hex(random_bytes(3))], ['nobody-' . bin2hex(random_bytes(3))]);
			self::fail('Invalid administrators were accepted');
		} catch (ValidationException $e) {
			self::assertSame(
				[['scopeId', 'required'], ['groups.0', PermissionService::CODE_UNKNOWN_GROUP], ['users.0', PermissionService::CODE_UNKNOWN_USER]],
				array_map(static fn (ValidationError $error): array => [$error->field, $error->code], $e->errors),
			);
		}
	}

	public function testSingleUsersCanBeAdministrators(): void {
		$schedule = $this->fixtures->schedule();
		$resource = $this->fixtures->resource($schedule);
		$this->service->setAdmins(AdminScope::Resource, $resource->getId(), [], [self::$plain->getUID()]);

		self::assertTrue($this->service->isResourceAdmin(self::$plain, $resource));
		self::assertFalse($this->service->isScheduleAdmin(self::$plain, $schedule->getId()));
		self::assertFalse($this->service->isResourceAdmin(self::$staff, $resource));

		$this->service->setAdmins(AdminScope::App, null, [], [self::$plain->getUID()]);
		self::assertTrue($this->service->isAppAdmin(self::$plain));
	}

	public function testAreaAdministratorsAdministerSubAreasSchedulesAndResources(): void {
		$state = $this->fixtures->area('State');
		$districts = $this->fixtures->area('Districts', $state);
		$district = $this->fixtures->area('District', $districts);
		$offices = $this->fixtures->area('Offices', $state);
		$inDistrict = $this->fixtures->schedule('District office', $district);
		$inOffices = $this->fixtures->schedule('Office', $offices);
		$withoutArea = $this->fixtures->schedule('Headquarters');
		$room = $this->fixtures->resource($inDistrict);
		$otherRoom = $this->fixtures->resource($inOffices);
		$this->service->setAdmins(AdminScope::Area, $districts->getId(), [self::$testUsers->groupId('facility')]);

		self::assertTrue($this->service->isAreaAdmin(self::$facility, $districts->getId()));
		self::assertTrue($this->service->isAreaAdmin(self::$facility, $district->getId()));
		self::assertFalse($this->service->isAreaAdmin(self::$facility, $state->getId()));
		self::assertFalse($this->service->isAreaAdmin(self::$facility, $offices->getId()));
		self::assertTrue($this->service->isScheduleAdmin(self::$facility, $inDistrict->getId()));
		self::assertFalse($this->service->isScheduleAdmin(self::$facility, $inOffices->getId()));
		self::assertFalse($this->service->isScheduleAdmin(self::$facility, $withoutArea->getId()));
		self::assertTrue($this->service->isResourceAdmin(self::$facility, $room));
		self::assertFalse($this->service->isResourceAdmin(self::$facility, $otherRoom));
		self::assertFalse($this->service->isAppAdmin(self::$facility));
		self::assertSame([$inDistrict->getId()], $this->service->administeredScheduleIds(self::$facility));

		self::assertTrue($this->service->maySetUpIn(self::$facility, $district->getId()));
		self::assertFalse($this->service->maySetUpIn(self::$facility, null));
		self::assertTrue($this->service->maySetUpIn(self::$ncAdmin, null));
		self::assertTrue($this->service->isScopeAdmin(self::$facility, AdminScope::Resource, $room->getId()));
		self::assertFalse($this->service->isScopeAdmin(self::$facility, AdminScope::Resource, $otherRoom->getId()));
		self::assertFalse($this->service->isScopeAdmin(self::$facility, AdminScope::Area, null));
		self::assertForbidden(fn (): mixed => $this->service->requireAreaAdmin(self::$facility, $offices->getId()));
		self::assertForbidden(fn (): mixed => $this->service->requireSetUpIn(self::$facility, null));
		self::assertForbidden(fn (): mixed => $this->service->requireScopeAdmin(self::$facility, AdminScope::App, null));
	}

	public function testAdminUsersOfIncludeAreaAdministratorsAndUsers(): void {
		$state = $this->fixtures->area('State');
		$district = $this->fixtures->area('District', $state);
		$resource = $this->fixtures->resource($this->fixtures->schedule('Office', $district));
		$this->service->setAdmins(AdminScope::Area, $state->getId(), [self::$testUsers->groupId('facility')]);
		$this->service->setAdmins(AdminScope::Resource, $resource->getId(), [], [self::$plain->getUID()]);

		$ids = array_map(static fn (IUser $user): string => $user->getUID(), $this->service->adminUsersOf($resource));
		sort($ids);
		$expected = [self::$plain->getUID(), self::$facility->getUID()];
		sort($expected);
		self::assertSame($expected, $ids);
	}

	public function testChangesToAdministratorsAreLoggedWithTheActor(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$service = new PermissionService(
			Server::get(AdminAssignmentMapper::class),
			Server::get(AreaMapper::class),
			Server::get(ScheduleMapper::class),
			Server::get(BookableResourceMapper::class),
			Server::get(PermissionMapper::class),
			Server::get(IGroupManager::class),
			Server::get(IUserManager::class),
			$this->db,
			$logger,
		);
		$facility = self::$testUsers->groupId('facility');
		$logger->expects(self::exactly(2))->method('info')->willReturnCallback(static function (string $message, array $context) use ($facility): void {
			self::assertStringContainsString('{actor}', $message);
			self::assertSame('schedule', $context['scope'] ?? null);
			self::assertContains($context['actor'] ?? null, [self::$ncAdmin->getUID(), 'system']);
			self::assertContains($context['added'] ?? null, ["group:{$facility}", '-']);
		});

		$service->setAdmins(AdminScope::Schedule, 3, [$facility], [], self::$ncAdmin);
		// Unchanged administrators are not logged.
		$service->setAdmins(AdminScope::Schedule, 3, [$facility], [], self::$ncAdmin);
		$service->setAdmins(AdminScope::Schedule, 3, []);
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
