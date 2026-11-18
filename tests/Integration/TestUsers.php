<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration;

use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Server;
use RuntimeException;

/**
 * Creates real Nextcloud users and groups with a unique prefix and removes them again.
 * Users and groups live outside the per-test transaction, so create them once per test class.
 */
final class TestUsers {
	private string $prefix;
	/** @var list<IUser> */
	private array $users = [];
	/** @var list<IGroup> */
	private array $groups = [];

	public function __construct() {
		$this->prefix = 'is-test-' . bin2hex(random_bytes(3)) . '-';
	}

	/**
	 * @param list<string> $groupIds unprefixed ids of groups created with group(), or "admin"
	 */
	public function user(string $name, array $groupIds = []): IUser {
		$user = Server::get(IUserManager::class)->createUser($this->userId($name), bin2hex(random_bytes(16)) . 'Aa1!');
		if ($user === false) {
			throw new RuntimeException("Could not create test user {$name}");
		}
		$user->setSystemEMailAddress($this->email($name));
		$this->users[] = $user;
		foreach ($groupIds as $groupId) {
			$group = Server::get(IGroupManager::class)->get($groupId === 'admin' ? 'admin' : $this->groupId($groupId));
			if ($group === null) {
				throw new RuntimeException("Unknown test group {$groupId}");
			}
			$group->addUser($user);
		}
		return $user;
	}

	public function group(string $name): void {
		$group = Server::get(IGroupManager::class)->createGroup($this->groupId($name));
		if ($group === null) {
			throw new RuntimeException("Could not create test group {$name}");
		}
		$this->groups[] = $group;
	}

	public function email(string $name): string {
		return $this->userId($name) . '@example.com';
	}

	public function userId(string $name): string {
		return $this->prefix . $name;
	}

	public function groupId(string $name): string {
		return $this->prefix . $name;
	}

	public static function signIn(?IUser $user): void {
		Server::get(IUserSession::class)->setUser($user);
	}

	public function cleanUp(): void {
		self::signIn(null);
		foreach ($this->users as $user) {
			$user->delete();
		}
		foreach ($this->groups as $group) {
			$group->delete();
		}
		$this->users = [];
		$this->groups = [];
	}
}
