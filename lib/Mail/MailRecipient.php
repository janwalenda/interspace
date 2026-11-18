<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Mail;

use OCP\IUser;

/**
 * Someone who receives a notification: a Nextcloud user or an external guest.
 */
final readonly class MailRecipient {
	public function __construct(
		public string $email,
		public ?string $name,
		public ?IUser $user = null,
	) {
	}
}
