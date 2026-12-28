<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Notification;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\ReservationSeriesMapper;
use OCA\Interspace\Domain\Enum\ParticipantRole;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends Nextcloud notifications for reservation events, next to the notification mails.
 *
 * Who is notified:
 * - invitation: participants and invitees with a Nextcloud account, when a reservation is created
 * - approval request: administrators of the booked resources that require approval, while a
 *   reservation is pending; the requests are removed once somebody decided or the series is gone
 * - approved, rejected: the owner
 *
 * Nobody is notified about their own action. Failures are logged and never interrupt the booking.
 */
final class ReservationNotifications {
	public const OBJECT_TYPE = 'reservation_series';

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly IManager $manager,
		private readonly ITimeFactory $timeFactory,
		private readonly BookableResourceMapper $resources,
		private readonly ReservationSeriesMapper $series,
		private readonly PermissionService $permissions,
		private readonly LoggerInterface $logger,
	) {
	}

	public function created(SeriesSnapshot $snapshot, string $actorUid): void {
		$this->safely(function () use ($snapshot, $actorUid): void {
			foreach ($this->participantUids($snapshot) as $userId) {
				if ($userId !== $actorUid) {
					$this->notify(NotificationSubject::Invitation, $snapshot, $userId, $actorUid);
				}
			}
			$this->requestApproval($snapshot, $actorUid);
		});
	}

	/**
	 * A change may make a reservation pending again or end the need for approval.
	 */
	public function updated(SeriesSnapshot $snapshot, string $actorUid): void {
		$this->safely(function () use ($snapshot, $actorUid): void {
			$this->dismiss($snapshot->series->getId(), NotificationSubject::ApprovalRequest);
			$this->requestApproval($snapshot, $actorUid);
		});
	}

	public function approved(SeriesSnapshot $snapshot, string $actorUid): void {
		$this->decided(NotificationSubject::Approved, $snapshot, $actorUid, null);
	}

	public function rejected(SeriesSnapshot $snapshot, string $actorUid, ?string $reason): void {
		$this->decided(NotificationSubject::Rejected, $snapshot, $actorUid, $reason);
	}

	/**
	 * Removes all notifications about a series once it is deleted completely.
	 *
	 * @param SeriesSnapshot $snapshot the deleted part of the series
	 */
	public function deleted(SeriesSnapshot $snapshot): void {
		$this->safely(function () use ($snapshot): void {
			$seriesId = $snapshot->series->getId();
			if ($this->series->findByIds([$seriesId]) === []) {
				$this->dismiss($seriesId, null);
			}
		});
	}

	private function decided(NotificationSubject $subject, SeriesSnapshot $snapshot, string $actorUid, ?string $reason): void {
		$this->safely(function () use ($subject, $snapshot, $actorUid, $reason): void {
			$this->dismiss($snapshot->series->getId(), NotificationSubject::ApprovalRequest);
			$owner = $snapshot->series->getOwnerUid();
			if ($owner !== $actorUid) {
				$this->notify($subject, $snapshot, $owner, $actorUid, $reason);
			}
		});
	}

	private function requestApproval(SeriesSnapshot $snapshot, string $actorUid): void {
		if ($snapshot->series->getReservationStatus() !== ReservationStatus::Pending) {
			return;
		}
		foreach ($this->approverUids($snapshot) as $userId) {
			if ($userId !== $actorUid) {
				$this->notify(NotificationSubject::ApprovalRequest, $snapshot, $userId, $snapshot->series->getOwnerUid());
			}
		}
	}

	/**
	 * Users taking part or invited, without guests.
	 *
	 * @return list<string>
	 */
	private function participantUids(SeriesSnapshot $snapshot): array {
		$userIds = [];
		foreach ($snapshot->participants as $participant) {
			$userId = $participant->getUserId();
			if ($participant->getParticipantRole() !== ParticipantRole::Guest && $userId !== null) {
				$userIds[$userId] = $userId;
			}
		}
		return array_values($userIds);
	}

	/**
	 * Administrators of the booked resources that require approval.
	 *
	 * @return list<string>
	 */
	private function approverUids(SeriesSnapshot $snapshot): array {
		$userIds = [];
		foreach ($this->resources->findByIds($snapshot->resourceIds) as $resource) {
			if (!$resource->getRequiresApproval()) {
				continue;
			}
			foreach ($this->permissions->adminUsersOf($resource) as $admin) {
				$userIds[$admin->getUID()] = $admin->getUID();
			}
		}
		return array_values($userIds);
	}

	private function notify(NotificationSubject $subject, SeriesSnapshot $snapshot, string $userId, string $actorUid, ?string $reason = null): void {
		$parameters = [Notifier::PARAM_TITLE => $snapshot->series->getTitle(), Notifier::PARAM_ACTOR => $actorUid];
		if ($reason !== null) {
			$parameters[Notifier::PARAM_REASON] = $reason;
		}
		$notification = $this->notification($snapshot->series->getId())
			->setUser($userId)
			->setDateTime($this->timeFactory->getDateTime())
			->setSubject($subject->value, $parameters);
		$this->manager->notify($notification);
	}

	/**
	 * Marks the notifications about a series as processed for every user.
	 *
	 * @param NotificationSubject|null $subject only notifications of this kind; null for all
	 */
	private function dismiss(int $seriesId, ?NotificationSubject $subject): void {
		$notification = $this->notification($seriesId);
		if ($subject !== null) {
			$notification->setSubject($subject->value);
		}
		$this->manager->markProcessed($notification);
	}

	private function notification(int $seriesId): INotification {
		return $this->manager->createNotification()
			->setApp(Application::APP_ID)
			->setObject(self::OBJECT_TYPE, (string)$seriesId);
	}

	/**
	 * @param callable(): void $send
	 */
	private function safely(callable $send): void {
		try {
			$send();
		} catch (Throwable $e) {
			$this->logger->error('Could not send Interspace notification', ['app' => Application::APP_ID, 'exception' => $e]);
		}
	}
}
