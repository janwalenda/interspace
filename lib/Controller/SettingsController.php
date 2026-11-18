<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\SettingsService;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * App-wide settings, managed by Interspace administrators.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceSettings from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class SettingsController extends OCSController {
	use ErrorResponses;

	public function __construct(
		IRequest $request,
		private readonly SettingsService $settings,
		private readonly PermissionService $permissions,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Get the app settings
	 *
	 * @return DataResponse<Http::STATUS_OK, InterspaceSettings, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Current settings
	 * 403: Not an Interspace administrator
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/settings')]
	public function show(): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			return new DataResponse($this->current());
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Change the app settings
	 *
	 * @param bool $pendingBlocksSlots Whether reservations waiting for approval block their time
	 * @return DataResponse<Http::STATUS_OK, InterspaceSettings, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Settings saved
	 * 403: Not an Interspace administrator
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/settings')]
	public function update(bool $pendingBlocksSlots): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$this->settings->setPendingBlocksSlots($pendingBlocksSlots);
			return new DataResponse($this->current());
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * @return InterspaceSettings
	 */
	private function current(): array {
		return ['pendingBlocksSlots' => $this->settings->pendingBlocksSlots()];
	}
}
