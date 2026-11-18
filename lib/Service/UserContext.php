<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Exception\ForbiddenException;
use OCP\IUser;
use OCP\IUserSession;

/**
 * The signed-in user of the current request.
 */
final class UserContext {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly IUserSession $session,
	) {
	}

	/**
	 * @throws ForbiddenException if nobody is signed in
	 */
	public function user(): IUser {
		$user = $this->session->getUser();
		if ($user === null) {
			throw new ForbiddenException('Sign-in required');
		}
		return $user;
	}
}
