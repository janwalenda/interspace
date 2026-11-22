<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Db\Quota;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\Input\QuotaInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\QuotaService;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * Quotas, managed by Interspace administrators.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceQuota from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class QuotaController extends OCSController {
	use ErrorResponses;

	public function __construct(
		IRequest $request,
		private readonly QuotaService $service,
		private readonly PermissionService $permissions,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List quotas
	 *
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceQuota>, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: All quotas
	 * 403: Not an Interspace administrator
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/quotas')]
	public function index(): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			return new DataResponse(array_map(self::serialize(...), $this->service->list()));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Create a quota
	 *
	 * @param string $unit "hours" or "reservations"
	 * @param int $amount Hours or reservations allowed per period
	 * @param string $period "day", "week", "month" or "year"
	 * @param string|null $groupId Nextcloud group the quota applies to; everybody if empty
	 * @param int|null $scheduleId Only count bookings in this schedule
	 * @param int|null $resourceId Only count bookings of this resource
	 * @return DataResponse<Http::STATUS_CREATED, InterspaceQuota, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 201: Quota created
	 * 400: Invalid input
	 * 403: Not an Interspace administrator
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/quotas')]
	public function create(string $unit, int $amount, string $period, ?string $groupId = null, ?int $scheduleId = null, ?int $resourceId = null): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$input = QuotaInput::fromArray(['unit' => $unit, 'amount' => $amount, 'period' => $period, 'groupId' => $groupId, 'scheduleId' => $scheduleId, 'resourceId' => $resourceId]);
			return new DataResponse(self::serialize($this->service->create($input)), Http::STATUS_CREATED);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Change a quota
	 *
	 * @param int $id ID of the quota
	 * @param string $unit "hours" or "reservations"
	 * @param int $amount Hours or reservations allowed per period
	 * @param string $period "day", "week", "month" or "year"
	 * @param string|null $groupId Nextcloud group the quota applies to; everybody if empty
	 * @param int|null $scheduleId Only count bookings in this schedule
	 * @param int|null $resourceId Only count bookings of this resource
	 * @return DataResponse<Http::STATUS_OK, InterspaceQuota, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Quota changed
	 * 400: Invalid input
	 * 403: Not an Interspace administrator
	 * 404: Quota not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/quotas/{id}', requirements: ['id' => '\d+'])]
	public function update(int $id, string $unit, int $amount, string $period, ?string $groupId = null, ?int $scheduleId = null, ?int $resourceId = null): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$input = QuotaInput::fromArray(['unit' => $unit, 'amount' => $amount, 'period' => $period, 'groupId' => $groupId, 'scheduleId' => $scheduleId, 'resourceId' => $resourceId]);
			return new DataResponse(self::serialize($this->service->update($id, $input)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Delete a quota
	 *
	 * @param int $id ID of the quota
	 * @return DataResponse<Http::STATUS_NO_CONTENT, array{}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 204: Quota deleted
	 * 403: Not an Interspace administrator
	 * 404: Quota not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/quotas/{id}', requirements: ['id' => '\d+'])]
	public function destroy(int $id): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$this->service->delete($id);
			return new DataResponse([], Http::STATUS_NO_CONTENT);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		}
	}

	/**
	 * @return InterspaceQuota
	 */
	private static function serialize(Quota $quota): array {
		return [
			'id' => $quota->getId(),
			'unit' => $quota->getQuotaUnit()->key(),
			'amount' => $quota->getAmount(),
			'period' => $quota->getQuotaPeriod()->key(),
			'groupId' => $quota->getGroupId(),
			'scheduleId' => $quota->getScheduleId(),
			'resourceId' => $quota->getResourceId(),
		];
	}
}
