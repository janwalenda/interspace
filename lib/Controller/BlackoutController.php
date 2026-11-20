<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use DateTimeImmutable;
use Exception;
use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Controller\Serializer\BlackoutSerializer;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\BlackoutConflict;
use OCA\Interspace\Service\BlackoutPeriod;
use OCA\Interspace\Service\BlackoutService;
use OCA\Interspace\Service\BlackoutSnapshot;
use OCA\Interspace\Service\Input\BlackoutInput;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * Blackouts: periods in which resources cannot be booked. Administrators of the affected resources
 * manage them; everybody who can see a resource sees its blackouts in the schedule.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceBlackout from ResponseDefinitions
 * @psalm-import-type InterspaceBlackoutPeriod from ResponseDefinitions
 * @psalm-import-type InterspaceBlackoutConflict from ResponseDefinitions
 * @psalm-import-type InterspaceBlackoutResult from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class BlackoutController extends OCSController {
	use ErrorResponses;

	public function __construct(
		IRequest $request,
		private readonly BlackoutService $service,
		private readonly BlackoutSerializer $serializer,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List the blackouts of resources the user administers
	 *
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceBlackout>, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Blackouts ordered by start
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/blackouts')]
	public function index(): DataResponse {
		try {
			return new DataResponse(array_map(fn (BlackoutSnapshot $s): array => $this->serializer->blackout($s), $this->service->list($this->userContext->user())));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Blackout occurrences of resources in a time range, for the schedule view
	 *
	 * @param list<int|string> $resourceIds Resources to show
	 * @param string $start Start of the range (ISO 8601)
	 * @param string $end End of the range (ISO 8601), at most 93 days after the start
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceBlackoutPeriod>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Blackout occurrences ordered by start
	 * 400: Invalid range
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/blackouts/periods')]
	public function periods(array $resourceIds, string $start, string $end): DataResponse {
		try {
			$user = $this->userContext->user();
			$ids = array_values(array_map(intval(...), array_filter($resourceIds, static fn (int|string $id): bool => is_int($id) || ctype_digit($id))));
			$periods = $this->service->periods($user, $ids, $this->timestamp('start', $start), $this->timestamp('end', $end));
			return new DataResponse(array_map(fn (BlackoutPeriod $p): array => $this->serializer->period($p), $periods));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Reservations a blackout would cover, without saving it
	 *
	 * @param list<int> $resourceIds Resources to block; all must belong to the same schedule
	 * @param string $title Title, e.g. "Maintenance"
	 * @param string $start Start (ISO 8601 with offset)
	 * @param string $end End (ISO 8601 with offset)
	 * @param array<string, mixed>|null $recurrence Recurrence rule, like for reservations
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceBlackoutConflict>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Covered reservation occurrences ordered by start
	 * 400: Invalid input
	 * 403: Not an administrator of every resource
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/blackouts/conflicts')]
	public function conflicts(array $resourceIds, string $title, string $start, string $end, ?array $recurrence = null): DataResponse {
		try {
			$conflicts = $this->service->conflicts($this->userContext->user(), $this->input($resourceIds, $title, $start, $end, $recurrence, null));
			return new DataResponse(array_map(fn (BlackoutConflict $c): array => $this->serializer->conflict($c), $conflicts));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Create a blackout
	 *
	 * @param list<int> $resourceIds Resources to block; all must belong to the same schedule
	 * @param string $title Title, e.g. "Maintenance"
	 * @param string $start Start (ISO 8601 with offset)
	 * @param string $end End (ISO 8601 with offset)
	 * @param array<string, mixed>|null $recurrence Recurrence rule, like for reservations
	 * @param string $conflicts "keep" or "cancel" the reservations the blackout covers
	 * @return DataResponse<Http::STATUS_CREATED, InterspaceBlackoutResult, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 201: Blackout created
	 * 400: Invalid input
	 * 403: Not an administrator of every resource
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/blackouts')]
	public function create(array $resourceIds, string $title, string $start, string $end, ?array $recurrence = null, string $conflicts = 'keep'): DataResponse {
		try {
			$result = $this->service->create($this->userContext->user(), $this->input($resourceIds, $title, $start, $end, $recurrence, $conflicts));
			return new DataResponse($this->serializer->result($result), Http::STATUS_CREATED);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Change a blackout
	 *
	 * @param int $id ID of the blackout
	 * @param list<int> $resourceIds Resources to block; all must belong to the same schedule
	 * @param string $title Title, e.g. "Maintenance"
	 * @param string $start Start (ISO 8601 with offset)
	 * @param string $end End (ISO 8601 with offset)
	 * @param array<string, mixed>|null $recurrence Recurrence rule, like for reservations
	 * @param string $conflicts "keep" or "cancel" the reservations the blackout covers
	 * @return DataResponse<Http::STATUS_OK, InterspaceBlackoutResult, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Blackout changed
	 * 400: Invalid input
	 * 403: Not an administrator of every resource
	 * 404: Blackout not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/blackouts/{id}', requirements: ['id' => '\d+'])]
	public function update(int $id, array $resourceIds, string $title, string $start, string $end, ?array $recurrence = null, string $conflicts = 'keep'): DataResponse {
		try {
			$result = $this->service->update($this->userContext->user(), $id, $this->input($resourceIds, $title, $start, $end, $recurrence, $conflicts));
			return new DataResponse($this->serializer->result($result));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Delete a blackout
	 *
	 * @param int $id ID of the blackout
	 * @return DataResponse<Http::STATUS_NO_CONTENT, array{}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 204: Blackout deleted
	 * 403: Not an administrator of every resource
	 * 404: Blackout not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/blackouts/{id}', requirements: ['id' => '\d+'])]
	public function destroy(int $id): DataResponse {
		try {
			$this->service->delete($this->userContext->user(), $id);
			return new DataResponse([], Http::STATUS_NO_CONTENT);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		}
	}

	/**
	 * @param list<int> $resourceIds
	 * @param array<string, mixed>|null $recurrence
	 * @throws ValidationException
	 */
	private function input(array $resourceIds, string $title, string $start, string $end, ?array $recurrence, ?string $conflicts): BlackoutInput {
		return BlackoutInput::fromArray([
			'resourceIds' => $resourceIds, 'title' => $title, 'start' => $start, 'end' => $end,
			'recurrence' => $recurrence, 'conflicts' => $conflicts,
		]);
	}

	/**
	 * @throws ValidationException
	 */
	private function timestamp(string $field, string $value): int {
		try {
			return (new DateTimeImmutable($value))->getTimestamp();
		} catch (Exception) {
			throw ValidationException::single($field, 'invalid', 'An ISO 8601 date and time is expected');
		}
	}
}
