<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Listener;

use OCA\Interspace\Db\AdminAssignment;
use OCA\Interspace\Db\AdminAssignmentMapper;
use OCA\Interspace\Db\CalendarLink;
use OCA\Interspace\Db\CalendarLinkMapper;
use OCA\Interspace\Db\CalendarToken;
use OCA\Interspace\Db\CalendarTokenMapper;
use OCA\Interspace\Db\Participant;
use OCA\Interspace\Db\ParticipantMapper;
use OCA\Interspace\Db\Permission;
use OCA\Interspace\Db\PermissionMapper;
use OCA\Interspace\Db\WaitlistRequest;
use OCA\Interspace\Db\WaitlistRequestMapper;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Listener\GroupDeletedListener;
use OCA\Interspace\Listener\UserDeletedListener;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\Fixtures;
use OCP\EventDispatcher\Event;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\IGroup;
use OCP\IUser;
use OCP\Server;
use OCP\User\Events\UserDeletedEvent;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(UserDeletedListener::class)]
#[CoversClass(GroupDeletedListener::class)]
final class DeletionListenerTest extends DatabaseTestCase {
	private const RESOURCE = 7;

	public function testUserDeletionRemovesPermissionsAdminAssignmentsParticipationsTokensCalendarLinksAndWaitlist(): void {
		$this->permission(PrincipalType::User, 'gone');
		$this->permission(PrincipalType::User, 'stays');
		$this->permission(PrincipalType::Group, 'gone');
		$this->admin(PrincipalType::User, 'gone');
		$this->admin(PrincipalType::Group, 'gone');
		$series = $this->fixtures->series([], []);
		$this->participant($series->getId(), 'gone');
		$this->token('gone');
		$link = new CalendarLink();
		$link->setEventUid('event');
		$link->setResourceId(self::RESOURCE);
		$link->setSeriesId($series->getId());
		$link->setOrganizerUid('gone');
		$link->setCreatedAt(Fixtures::NOW);
		Server::get(CalendarLinkMapper::class)->insert($link);
		$request = new WaitlistRequest();
		$request->setUserId('gone');
		$request->setResourceId(self::RESOURCE);
		$request->setStartsAt(Fixtures::NOW + 3_600);
		$request->setEndsAt(Fixtures::NOW + 7_200);
		$request->setCreatedAt(Fixtures::NOW);
		Server::get(WaitlistRequestMapper::class)->insert($request);

		Server::get(UserDeletedListener::class)->handle(new UserDeletedEvent($this->user('gone')));

		self::assertSame(['User:stays', 'Group:gone'], $this->principals());
		self::assertSame([], Server::get(ParticipantMapper::class)->findBySeries($series->getId()));
		self::assertSame([], Server::get(CalendarTokenMapper::class)->findByOwner('gone'));
		self::assertNull(Server::get(CalendarLinkMapper::class)->findBySeries($series->getId()));
		self::assertSame([], Server::get(WaitlistRequestMapper::class)->findByUser('gone'));
		self::assertSame([PrincipalType::Group], array_map(
			static fn (AdminAssignment $a): PrincipalType => $a->getPrincipalTypeEnum(),
			Server::get(AdminAssignmentMapper::class)->findForUser('gone', ['gone']),
		));
	}

	public function testGroupDeletionRemovesPermissionsAndAdminAssignments(): void {
		$this->permission(PrincipalType::Group, 'gone');
		$this->permission(PrincipalType::User, 'gone');
		$this->admin(PrincipalType::Group, 'gone');
		$this->admin(PrincipalType::User, 'gone');

		Server::get(GroupDeletedListener::class)->handle(new GroupDeletedEvent($this->group('gone')));

		self::assertSame(['User:gone'], $this->principals());
		self::assertSame([PrincipalType::User], array_map(
			static fn (AdminAssignment $a): PrincipalType => $a->getPrincipalTypeEnum(),
			Server::get(AdminAssignmentMapper::class)->findForUser('gone', ['gone']),
		));
	}

	public function testOtherEventsAreIgnored(): void {
		$this->permission(PrincipalType::User, 'stays');

		Server::get(UserDeletedListener::class)->handle(new Event());
		Server::get(GroupDeletedListener::class)->handle(new Event());

		self::assertSame(['User:stays'], $this->principals());
	}

	/**
	 * @return list<string>
	 */
	private function principals(): array {
		return array_map(
			static fn (Permission $p): string => $p->getPrincipalTypeEnum()->name . ':' . $p->getPrincipalId(),
			Server::get(PermissionMapper::class)->findByResource(self::RESOURCE),
		);
	}

	private function permission(PrincipalType $type, string $id): void {
		$permission = new Permission();
		$permission->setResourceId(self::RESOURCE);
		$permission->setPrincipalTypeEnum($type);
		$permission->setPrincipalId($id);
		$permission->setPermissionLevel(PermissionLevel::Book);
		Server::get(PermissionMapper::class)->insert($permission);
	}

	private function admin(PrincipalType $type, string $id): void {
		$admin = new AdminAssignment();
		$admin->setAdminScope(AdminScope::Area);
		$admin->setScopeId(1);
		$admin->setPrincipalTypeEnum($type);
		$admin->setPrincipalId($id);
		Server::get(AdminAssignmentMapper::class)->insert($admin);
	}

	private function participant(int $seriesId, string $userId): void {
		$participant = new Participant();
		$participant->setSeriesId($seriesId);
		$participant->setUserId($userId);
		Server::get(ParticipantMapper::class)->insert($participant);
	}

	private function token(string $owner): void {
		$token = new CalendarToken();
		$token->setOwnerUid($owner);
		$token->setToken(bin2hex(random_bytes(16)));
		$token->setCreatedAt(Fixtures::NOW);
		Server::get(CalendarTokenMapper::class)->insert($token);
	}

	private function user(string $uid): IUser {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}

	private function group(string $gid): IGroup {
		$group = $this->createStub(IGroup::class);
		$group->method('getGID')->willReturn($gid);
		return $group;
	}
}
