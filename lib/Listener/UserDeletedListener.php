<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Listener;

use OCA\Interspace\Db\AdminAssignmentMapper;
use OCA\Interspace\Db\CalendarLinkMapper;
use OCA\Interspace\Db\CalendarTokenMapper;
use OCA\Interspace\Db\ParticipantMapper;
use OCA\Interspace\Db\PermissionMapper;
use OCA\Interspace\Db\WaitlistRequestMapper;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;

/**
 * Removes permissions, administrator assignments, participations, calendar tokens, calendar links
 * and waitlist requests of deleted users.
 * Reservation series owned by the user are kept as history.
 *
 * @template-implements IEventListener<Event>
 */
final class UserDeletedListener implements IEventListener {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly PermissionMapper $permissions,
		private readonly AdminAssignmentMapper $admins,
		private readonly ParticipantMapper $participants,
		private readonly CalendarTokenMapper $tokens,
		private readonly CalendarLinkMapper $calendarLinks,
		private readonly WaitlistRequestMapper $waitlist,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof UserDeletedEvent) {
			return;
		}
		$userId = $event->getUser()->getUID();
		$this->permissions->deleteByPrincipal(PrincipalType::User, $userId);
		$this->admins->deleteByPrincipal(PrincipalType::User, $userId);
		$this->participants->deleteByUser($userId);
		$this->tokens->deleteByOwner($userId);
		$this->calendarLinks->deleteByOrganizer($userId);
		$this->waitlist->deleteByUser($userId);
	}
}
