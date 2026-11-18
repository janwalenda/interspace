<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\Db\Permission;
use OCA\Interspace\Db\PermissionMapper;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\PermissionInput;
use OCA\Interspace\Service\Input\ResourceInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ResourceCatalogService;
use OCA\Interspace\Service\ResourceService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ResourceService::class)]
final class ResourceServiceTest extends DatabaseTestCase {
	private static TestUsers $testUsers;

	private ResourceService $service;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('staff');
		self::$testUsers->user('alice');
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->service = Server::get(ResourceService::class);
	}

	public function testCreateAndUpdatePersistAllFields(): void {
		$schedule = $this->fixtures->schedule();
		$catalog = Server::get(ResourceCatalogService::class);
		$type = $catalog->createType('Room', null);
		$group = $catalog->createGroup('Floor 1', null);

		$created = $this->service->create(ResourceInput::fromArray([
			'scheduleId' => $schedule->getId(), 'typeId' => $type->getId(), 'groupId' => $group->getId(), 'name' => 'Room A',
			'minDuration' => 15, 'maxDuration' => 120, 'bufferTime' => 10, 'requiresApproval' => true, 'color' => '#00FF00',
		]));
		$loaded = $this->service->find($created->getId());
		self::assertSame('Room A', $loaded->getName());
		self::assertSame($type->getId(), $loaded->getTypeId());
		self::assertSame(10, $loaded->getBufferTime());
		self::assertTrue($loaded->getRequiresApproval());
		self::assertSame('#00ff00', $loaded->getColor());
		self::assertGreaterThan(0, $loaded->getCreatedAt());

		$updated = $this->service->update($created->getId(), ResourceInput::fromArray(['scheduleId' => $schedule->getId(), 'name' => 'Room B', 'status' => 'hidden']));
		self::assertSame('Room B', $updated->getName());
		self::assertSame(ResourceStatus::Hidden, $updated->getResourceStatus());
		self::assertNull($updated->getTypeId());
		self::assertNull($updated->getBufferTime());
		self::assertContains($created->getId(), array_map(static fn ($r): int => $r->getId(), $this->service->findAll()));
	}

	public function testUnknownReferencesAreRejected(): void {
		try {
			$this->service->create(ResourceInput::fromArray(['scheduleId' => PHP_INT_MAX, 'typeId' => PHP_INT_MAX, 'groupId' => PHP_INT_MAX, 'name' => 'X']));
			self::fail('Unknown references were accepted');
		} catch (ValidationException $e) {
			self::assertSame(['scheduleId', 'typeId', 'groupId'], array_map(static fn (ValidationError $error): string => $error->field, $e->errors));
		}
	}

	public function testDeleteRemovesPermissionsAndAdminGroups(): void {
		$resource = $this->fixtures->resource($this->fixtures->schedule());
		$this->service->setPermissions($resource->getId(), [new PermissionInput(PrincipalType::Group, self::$testUsers->groupId('staff'), PermissionLevel::Book)]);
		Server::get(PermissionService::class)->setAdminGroups(AdminScope::Resource, $resource->getId(), [self::$testUsers->groupId('staff')]);

		$this->service->delete($resource->getId());

		self::assertSame([], Server::get(PermissionMapper::class)->findByResource($resource->getId()));
		self::assertSame([], Server::get(PermissionService::class)->adminAssignments(AdminScope::Resource, $resource->getId()));
		$this->expectException(NotFoundException::class);
		$this->service->find($resource->getId());
	}

	public function testBookedResourcesCannotBeDeleted(): void {
		$resource = $this->fixtures->resource($this->fixtures->schedule());
		$this->fixtures->series([$resource], []);

		$this->expectException(ConflictException::class);
		$this->service->delete($resource->getId());
	}

	public function testSetPermissionsReplacesEntries(): void {
		$resource = $this->fixtures->resource($this->fixtures->schedule());
		$aliceUid = self::$testUsers->userId('alice');
		$this->service->setPermissions($resource->getId(), [new PermissionInput(PrincipalType::Group, self::$testUsers->groupId('staff'), PermissionLevel::View)]);

		$saved = $this->service->setPermissions($resource->getId(), [new PermissionInput(PrincipalType::User, $aliceUid, PermissionLevel::Book)]);

		self::assertSame(['User:' . $aliceUid . ':Book'], array_map(
			static fn (Permission $p): string => $p->getPrincipalTypeEnum()->name . ':' . $p->getPrincipalId() . ':' . $p->getPermissionLevel()->name,
			$this->service->permissions($resource->getId()),
		));
		self::assertCount(1, $saved);
		self::assertSame([], $this->service->setPermissions($resource->getId(), []));
	}

	public function testSetPermissionsRejectsUnknownPrincipals(): void {
		$resource = $this->fixtures->resource($this->fixtures->schedule());

		try {
			$this->service->setPermissions($resource->getId(), [
				new PermissionInput(PrincipalType::User, 'nobody-' . bin2hex(random_bytes(3)), PermissionLevel::View),
				new PermissionInput(PrincipalType::Group, self::$testUsers->groupId('staff'), PermissionLevel::View),
				new PermissionInput(PrincipalType::Group, 'nogroup-' . bin2hex(random_bytes(3)), PermissionLevel::View),
			]);
			self::fail('Unknown principals were accepted');
		} catch (ValidationException $e) {
			self::assertSame(['permissions.0.id', 'permissions.2.id'], array_map(static fn (ValidationError $error): string => $error->field, $e->errors));
		}
	}

	public function testUnknownResourcesAreNotFound(): void {
		$this->expectException(NotFoundException::class);
		$this->service->permissions(PHP_INT_MAX);
	}
}
