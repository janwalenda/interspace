<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Domain\Enum\MailType;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\Input\InputReader;
use OCA\Interspace\Service\NotificationPreferences;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * The current user's notification mail preferences.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceNotificationPreferences from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class NotificationController extends OCSController {
	use ErrorResponses;

	public function __construct(
		IRequest $request,
		private readonly NotificationPreferences $preferences,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Get which notification mails the current user receives
	 *
	 * @return DataResponse<Http::STATUS_OK, InterspaceNotificationPreferences, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Enabled state per mail type (created, invitation, approval_request, updated, deleted, approved, rejected, reminder_start, reminder_end, released, waitlist_available)
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/me/notifications')]
	public function show(): DataResponse {
		try {
			return new DataResponse($this->preferences->all($this->userContext->user()));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Change which notification mails the current user receives
	 *
	 * @param array<string, bool> $preferences Enabled state per mail type; omitted types stay unchanged
	 * @return DataResponse<Http::STATUS_OK, InterspaceNotificationPreferences, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Preferences saved
	 * 400: Unknown mail type or non-boolean value
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/me/notifications')]
	public function update(array $preferences): DataResponse {
		try {
			$user = $this->userContext->user();
			$input = new InputReader($preferences, 'preferences.');
			$changes = [];
			foreach (array_keys($preferences) as $key) {
				$type = MailType::fromKey($key);
				if ($type === null) {
					$input->error($key, InputReader::CODE_INVALID, 'Unknown mail type; use one of: ' . implode(', ', MailType::keys()));
					continue;
				}
				$changes[] = [$type, $input->bool($key, true)];
			}
			$input->throwIfInvalid();
			foreach ($changes as [$type, $enabled]) {
				$this->preferences->setEnabled($user, $type, $enabled);
			}
			return new DataResponse($this->preferences->all($user));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}
}
