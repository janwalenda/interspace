<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Listener;

use OCA\Interspace\Db\AdminAssignmentMapper;
use OCA\Interspace\Db\PermissionMapper;
use OCA\Interspace\Db\QuotaMapper;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Group\Events\GroupDeletedEvent;

/**
 * Removes permissions and administrator assignments of deleted groups.
 *
 * @template-implements IEventListener<Event>
 */
final class GroupDeletedListener implements IEventListener {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly PermissionMapper $permissions,
		private readonly AdminAssignmentMapper $admins,
		private readonly QuotaMapper $quotas,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof GroupDeletedEvent) {
			return;
		}
		$groupId = $event->getGroup()->getGID();
		$this->permissions->deleteByPrincipal(PrincipalType::Group, $groupId);
		$this->admins->deleteByPrincipal(PrincipalType::Group, $groupId);
		$this->quotas->deleteByGroup($groupId);
	}
}
