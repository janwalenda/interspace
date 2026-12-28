<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Notification;

use OCA\Interspace\AppInfo\Application;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

/**
 * Renders Interspace notifications in the recipient's language.
 *
 * The notification stores only the reservation title, the acting user and an optional reason
 * (see ReservationNotifications); display names are looked up when the notification is shown.
 */
final class Notifier implements INotifier {
	public const PARAM_TITLE = 'title';
	public const PARAM_ACTOR = 'actor';
	public const PARAM_REASON = 'reason';
	private const ICON = 'app-dark.svg';

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly IFactory $l10nFactory,
		private readonly IURLGenerator $urlGenerator,
		private readonly IUserManager $userManager,
	) {
	}

	#[\Override]
	public function getID(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getName(): string {
		return $this->l10nFactory->get(Application::APP_ID)->t('Interspace');
	}

	#[\Override]
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID) {
			throw new UnknownNotificationException();
		}
		$subject = NotificationSubject::tryFrom($notification->getSubject()) ?? throw new UnknownNotificationException();
		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);

		$parameters = $notification->getSubjectParameters();
		$title = self::stringParameter($parameters, self::PARAM_TITLE) ?? '';
		$actorUid = self::stringParameter($parameters, self::PARAM_ACTOR) ?? '';
		$actorName = $this->userManager->getDisplayName($actorUid) ?? $actorUid;
		$richParameters = [
			'reservation' => ['type' => 'highlight', 'id' => $notification->getObjectId(), 'name' => $title],
			'user' => ['type' => 'user', 'id' => $actorUid, 'name' => $actorName],
		];

		$richSubject = match ($subject) {
			NotificationSubject::Invitation => $l->t('{user} invited you to {reservation}'),
			NotificationSubject::ApprovalRequest => $l->t('{user} requested {reservation}, which needs your approval'),
			NotificationSubject::Approved => $l->t('{user} approved your reservation {reservation}'),
			NotificationSubject::Rejected => $l->t('{user} rejected your reservation {reservation}'),
		};
		$notification->setRichSubject($richSubject, $richParameters);
		$notification->setParsedSubject(strtr($richSubject, ['{user}' => $actorName, '{reservation}' => $title]));

		$reason = self::stringParameter($parameters, self::PARAM_REASON);
		if ($subject === NotificationSubject::Rejected && $reason !== null && $reason !== '') {
			$notification->setParsedMessage($l->t('Reason: %s', [$reason]));
		}

		$notification->setLink($this->urlGenerator->linkToRouteAbsolute(Application::APP_ID . '.page.index'));
		$notification->setIcon($this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, self::ICON)));
		return $notification;
	}

	/**
	 * @param array<array-key, mixed> $parameters
	 */
	private static function stringParameter(array $parameters, string $key): ?string {
		return isset($parameters[$key]) && is_string($parameters[$key]) ? $parameters[$key] : null;
	}
}
