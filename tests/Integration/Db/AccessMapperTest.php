<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Db;

use OCA\Interspace\Db\AdminAssignment;
use OCA\Interspace\Db\AdminAssignmentMapper;
use OCA\Interspace\Db\Permission;
use OCA\Interspace\Db\PermissionMapper;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PermissionMapper::class)]
#[CoversClass(AdminAssignmentMapper::class)]
final class AccessMapperTest extends DatabaseTestCase {
	private const RESOURCE = 101;
	private const OTHER_RESOURCE = 102;

	public function testFindForUserIncludesDirectAndGroupPermissions(): void {
		$mapper = Server::get(PermissionMapper::class);
		$direct = $this->permission(self::RESOURCE, PrincipalType::User, 'alice', PermissionLevel::View);
		$viaGroup = $this->permission(self::OTHER_RESOURCE, PrincipalType::Group, 'staff', PermissionLevel::Book);
		$this->permission(self::RESOURCE, PrincipalType::User, 'bob', PermissionLevel::Book);
		$this->permission(self::RESOURCE, PrincipalType::Group, 'guests', PermissionLevel::Book);
		// A group named like the user must not match the user principal (and vice versa).
		$this->permission(self::RESOURCE, PrincipalType::Group, 'alice', PermissionLevel::Book);

		$ids = static fn (array $permissions): array => array_map(static fn (Permission $p): int => $p->getId(), $permissions);
		self::assertSame([$direct->getId(), $viaGroup->getId()], $ids($mapper->findForUser('alice', ['staff'])));
		self::assertSame([$direct->getId()], $ids($mapper->findForUser('alice', [])));
		self::assertSame([$viaGroup->getId()], $ids($mapper->findForUser('alice', ['staff'], self::OTHER_RESOURCE)));
	}

	public function testFindAndDeletePermissions(): void {
		$mapper = Server::get(PermissionMapper::class);
		$this->permission(self::RESOURCE, PrincipalType::User, 'alice', PermissionLevel::View);
		$this->permission(self::RESOURCE, PrincipalType::Group, 'staff', PermissionLevel::Book);
		$this->permission(self::OTHER_RESOURCE, PrincipalType::Group, 'staff', PermissionLevel::Book);

		self::assertCount(2, $mapper->findByResource(self::RESOURCE));
		self::assertSame(2, $mapper->deleteByPrincipal(PrincipalType::Group, 'staff'));
		self::assertSame(0, $mapper->deleteByPrincipal(PrincipalType::User, 'staff'));
		self::assertSame(1, $mapper->deleteByResource(self::RESOURCE));
		self::assertSame([], $mapper->findByResource(self::RESOURCE));
	}

	public function testAdminAssignmentsByGroupAndScope(): void {
		$mapper = Server::get(AdminAssignmentMapper::class);
		$appAdmins = $this->admin(AdminScope::App, null, 'it');
		$scheduleAdmins = $this->admin(AdminScope::Schedule, 5, 'facility');
		$this->admin(AdminScope::Schedule, 6, 'facility');
		$this->admin(AdminScope::Resource, 5, 'it');

		$ids = static fn (array $assignments): array => array_map(static fn (AdminAssignment $a): int => $a->getId(), $assignments);
		self::assertSame([$appAdmins->getId()], $ids($mapper->findByScope(AdminScope::App)));
		self::assertSame([$scheduleAdmins->getId()], $ids($mapper->findByScope(AdminScope::Schedule, 5)));
		self::assertCount(4, $mapper->findByGroups(['it', 'facility', 'unknown']));
		self::assertCount(2, $mapper->findByGroups(['facility']));
		self::assertSame([], $mapper->findByGroups([]));

		self::assertSame(2, $mapper->deleteByGroup('facility'));
		self::assertCount(2, $mapper->findByGroups(['it', 'facility']));
	}

	private function permission(int $resourceId, PrincipalType $type, string $principalId, PermissionLevel $level): Permission {
		$permission = new Permission();
		$permission->setResourceId($resourceId);
		$permission->setPrincipalTypeEnum($type);
		$permission->setPrincipalId($principalId);
		$permission->setPermissionLevel($level);
		return Server::get(PermissionMapper::class)->insert($permission);
	}

	private function admin(AdminScope $scope, ?int $scopeId, string $groupId): AdminAssignment {
		$assignment = new AdminAssignment();
		$assignment->setAdminScope($scope);
		$assignment->setScopeId($scopeId);
		$assignment->setGroupId($groupId);
		return Server::get(AdminAssignmentMapper::class)->insert($assignment);
	}
}
