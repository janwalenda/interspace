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

	public function testAdminAssignmentsByPrincipalAndScope(): void {
		$mapper = Server::get(AdminAssignmentMapper::class);
		$appAdmins = $this->admin(AdminScope::App, null, PrincipalType::Group, 'it');
		$scheduleAdmins = $this->admin(AdminScope::Schedule, 5, PrincipalType::Group, 'facility');
		$scheduleUser = $this->admin(AdminScope::Schedule, 5, PrincipalType::User, 'alice');
		$this->admin(AdminScope::Schedule, 6, PrincipalType::Group, 'facility');
		$this->admin(AdminScope::Resource, 5, PrincipalType::Group, 'it');
		// A user named like a group is not a member of it.
		$this->admin(AdminScope::Area, 1, PrincipalType::User, 'facility');

		$ids = static fn (array $assignments): array => array_map(static fn (AdminAssignment $a): int => $a->getId(), $assignments);
		self::assertSame([$appAdmins->getId()], $ids($mapper->findByScope(AdminScope::App)));
		// Groups come before users.
		self::assertSame([$scheduleAdmins->getId(), $scheduleUser->getId()], $ids($mapper->findByScope(AdminScope::Schedule, 5)));
		self::assertCount(4, $mapper->findForUser('nobody', ['it', 'facility', 'unknown']));
		self::assertCount(3, $mapper->findForUser('alice', ['facility']));
		self::assertCount(1, $mapper->findForUser('facility', []));
		self::assertSame([], $mapper->findForUser('nobody', []));

		self::assertSame(2, $mapper->deleteByPrincipal(PrincipalType::Group, 'facility'));
		// Only the user assignment of schedule 5 is left.
		self::assertSame(1, $mapper->deleteByScope(AdminScope::Schedule, 5) + $mapper->deleteByScope(AdminScope::Schedule, 6));
		self::assertCount(2, $mapper->findForUser('nobody', ['it', 'facility']));
		self::assertSame(1, $mapper->deleteByPrincipal(PrincipalType::User, 'facility'));
	}

	private function permission(int $resourceId, PrincipalType $type, string $principalId, PermissionLevel $level): Permission {
		$permission = new Permission();
		$permission->setResourceId($resourceId);
		$permission->setPrincipalTypeEnum($type);
		$permission->setPrincipalId($principalId);
		$permission->setPermissionLevel($level);
		return Server::get(PermissionMapper::class)->insert($permission);
	}

	private function admin(AdminScope $scope, ?int $scopeId, PrincipalType $type, string $principalId): AdminAssignment {
		$assignment = new AdminAssignment();
		$assignment->setAdminScope($scope);
		$assignment->setScopeId($scopeId);
		$assignment->setPrincipalTypeEnum($type);
		$assignment->setPrincipalId($principalId);
		return Server::get(AdminAssignmentMapper::class)->insert($assignment);
	}
}
