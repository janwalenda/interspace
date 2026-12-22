<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Controller\Serializer\ScheduleSerializer;
use OCA\Interspace\Db\Schedule;
use OCA\Interspace\Domain\Schedule\GeneratedSlot;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * Schedules and their slot layouts.
 *
 * Reading is open to all signed-in users. Creating and deleting a schedule requires an administrator
 * of its area, or an Interspace administrator for schedules without an area. Updating requires an
 * administrator of the schedule; moving it to another area also requires administering both areas.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceSchedule from ResponseDefinitions
 * @psalm-import-type InterspaceScheduleDetails from ResponseDefinitions
 * @psalm-import-type InterspaceGeneratedSlot from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class ScheduleController extends OCSController {
	use ErrorResponses;

	private const DEFAULT_SLOT_DAYS = 7;

	public function __construct(
		IRequest $request,
		private readonly ScheduleService $service,
		private readonly ScheduleSerializer $serializer,
		private readonly PermissionService $permissions,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List all schedules
	 *
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceSchedule>, array{}>
	 *
	 * 200: Schedules ordered by name
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/schedules')]
	public function index(): DataResponse {
		return new DataResponse(array_map(
			fn (Schedule $schedule): array => $this->serializer->schedule($schedule),
			$this->service->findAll(),
		));
	}

	/**
	 * Get a schedule with its slot layout
	 *
	 * @param int $id ID of the schedule
	 * @return DataResponse<Http::STATUS_OK, InterspaceScheduleDetails, array{}>|DataResponse<Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Schedule returned
	 * 404: Schedule not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/schedules/{id}', requirements: ['id' => '\d+'])]
	public function show(int $id): DataResponse {
		try {
			return new DataResponse($this->serializer->details($this->service->find($id), $this->service->layout($id)));
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		}
	}

	/**
	 * Get the concrete slots of a schedule for consecutive days
	 *
	 * @param int $id ID of the schedule
	 * @param string $from First local day (Y-m-d) in the schedule time zone
	 * @param int $days Number of days, 1 to 62
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceGeneratedSlot>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Slots ordered by start time
	 * 400: Invalid date or number of days
	 * 404: Schedule not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/schedules/{id}/slots', requirements: ['id' => '\d+'])]
	public function slots(int $id, string $from, int $days = self::DEFAULT_SLOT_DAYS): DataResponse {
		try {
			return new DataResponse(array_map(
				fn (GeneratedSlot $slot): array => $this->serializer->generatedSlot($slot),
				$this->service->generateSlots($id, $from, $days),
			));
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Create a schedule
	 *
	 * @param string $name Name of the schedule
	 * @param string $timezone IANA time zone, e.g. Europe/Berlin
	 * @param list<array{weekday?: int|null, startMinute: int, endMinute: int, bookable?: bool, label?: string|null}> $slots Slot layout; minutes from local midnight
	 * @param string|null $description Optional description
	 * @param int $weekStart First day of the week (ISO, 1 = Monday)
	 * @param int $daysVisible Number of days shown at once (1-7)
	 * @param int|null $areaId Area the schedule belongs to, null for none
	 * @return DataResponse<Http::STATUS_CREATED, InterspaceScheduleDetails, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 201: Schedule created
	 * 400: Invalid input
	 * 403: Not an administrator of the area, or not an Interspace administrator for schedules without an area
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/schedules')]
	public function create(string $name, string $timezone, array $slots, ?string $description = null, int $weekStart = 1, int $daysVisible = 7, ?int $areaId = null): DataResponse {
		try {
			$this->permissions->requireSetUpIn($this->userContext->user(), $areaId);
			$input = ScheduleInput::fromArray([
				'name' => $name,
				'timezone' => $timezone,
				'slots' => $slots,
				'description' => $description,
				'weekStart' => $weekStart,
				'daysVisible' => $daysVisible,
				'areaId' => $areaId,
			]);
			$schedule = $this->service->create($input);
			return new DataResponse($this->serializer->details($schedule, $input->layout), Http::STATUS_CREATED);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Replace a schedule and its slot layout
	 *
	 * @param int $id ID of the schedule
	 * @param string $name Name of the schedule
	 * @param string $timezone IANA time zone, e.g. Europe/Berlin
	 * @param list<array{weekday?: int|null, startMinute: int, endMinute: int, bookable?: bool, label?: string|null}> $slots Slot layout; minutes from local midnight
	 * @param string|null $description Optional description
	 * @param int $weekStart First day of the week (ISO, 1 = Monday)
	 * @param int $daysVisible Number of days shown at once (1-7)
	 * @param int|null $areaId Area the schedule belongs to, null for none; changing it moves the schedule
	 * @return DataResponse<Http::STATUS_OK, InterspaceScheduleDetails, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Schedule updated
	 * 400: Invalid input
	 * 403: Not an administrator of the schedule, or of both areas when moving it
	 * 404: Schedule not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/schedules/{id}', requirements: ['id' => '\d+'])]
	public function update(int $id, string $name, string $timezone, array $slots, ?string $description = null, int $weekStart = 1, int $daysVisible = 7, ?int $areaId = null): DataResponse {
		try {
			$schedule = $this->service->find($id);
			$user = $this->userContext->user();
			$this->permissions->requireScheduleAdmin($user, $id);
			if ($areaId !== $schedule->getAreaId()) {
				$this->permissions->requireSetUpIn($user, $schedule->getAreaId());
				$this->permissions->requireSetUpIn($user, $areaId);
			}
			$input = ScheduleInput::fromArray([
				'name' => $name,
				'timezone' => $timezone,
				'slots' => $slots,
				'description' => $description,
				'weekStart' => $weekStart,
				'daysVisible' => $daysVisible,
				'areaId' => $areaId,
			]);
			$schedule = $this->service->update($id, $input);
			return new DataResponse($this->serializer->details($schedule, $input->layout));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		}
	}

	/**
	 * Delete a schedule without resources
	 *
	 * @param int $id ID of the schedule
	 * @return DataResponse<Http::STATUS_NO_CONTENT, array{}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT, InterspaceError, array{}>
	 *
	 * 204: Schedule deleted
	 * 403: Not an administrator of the area, or not an Interspace administrator for schedules without an area
	 * 404: Schedule not found
	 * 409: The schedule still has resources
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/schedules/{id}', requirements: ['id' => '\d+'])]
	public function destroy(int $id): DataResponse {
		try {
			$this->permissions->requireSetUpIn($this->userContext->user(), $this->service->find($id)->getAreaId());
			$this->service->delete($id);
			return new DataResponse([], Http::STATUS_NO_CONTENT);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ConflictException $e) {
			return $this->conflict($e);
		}
	}
}
