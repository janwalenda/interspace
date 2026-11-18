<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Domain\Enum\MailType;
use OCP\Config\IUserConfig;
use OCP\IUser;

/**
 * Per-user opt-out of notification mails, stored as Nextcloud user preferences.
 */
final class NotificationPreferences {
	private const KEY_PREFIX = 'mail_';
	private const DEFAULT_ENABLED = true;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly IUserConfig $config,
	) {
	}

	public function isEnabled(IUser $user, MailType $type): bool {
		return $this->config->getValueBool($user->getUID(), Application::APP_ID, self::KEY_PREFIX . $type->key(), self::DEFAULT_ENABLED);
	}

	public function setEnabled(IUser $user, MailType $type, bool $enabled): void {
		$this->config->setValueBool($user->getUID(), Application::APP_ID, self::KEY_PREFIX . $type->key(), $enabled);
	}

	/**
	 * @return array<string, bool> enabled state per mail type key
	 */
	public function all(IUser $user): array {
		$preferences = [];
		foreach (MailType::cases() as $type) {
			$preferences[$type->key()] = $this->isEnabled($user, $type);
		}
		return $preferences;
	}
}
