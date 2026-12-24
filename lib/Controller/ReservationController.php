<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Controller\Serializer\ReservationSerializer;
use OCA\Interspace\Domain\Enum\ChangeScope;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\RuleViolationException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\CheckInService;
use OCA\Interspace\Service\Input\InputReader;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\OccupancyEntry;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\SelectedReservation;
use OCA\Interspace\Service\SeriesSnapshot;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUser;

/**
 * Reservations: occupancy of resources, details, booking, changing and cancelling.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceOccupancy from ResponseDefinitions
 * @psalm-import-type InterspaceReservation from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class ReservationController extends OCSController {
	use ErrorResponses;

	public const CODE_INVALID_SCOPE = 'invalid_scope';

	public function __construct(
		IRequest $request,
		private readonly ReservationService $service,
		private readonly ReservationSerializer $serializer,
		private readonly UserContext $userContext,
		private readonly CheckInService $checkIns,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List the occupancy of resources in a time range
	 *
	 * Titles and owners are only included for reservations the current user manages or takes part in.
	 *
	 * @param list<string> $resourceIds IDs of the resources to show
	 * @param string $start Start of the range (ISO 8601 with offset)
	 * @param string $end End of the range, at most 93 days after the start
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceOccupancy>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Occurrences ordered by start
	 * 400: Invalid range
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/reservations')]
	public function index(array $resourceIds, string $start, string $end): DataResponse {
		try {
			// Query strings deliver ids as strings; convert digit strings and let the reader reject the rest.
			$ids = array_map(static fn (string $id): int|string => ctype_digit($id) ? (int)$id : $id, $resourceIds);
			$input = new InputReader(['resourceIds' => $ids, 'start' => $start, 'end' => $end]);
			$ids = $input->intList('resourceIds', 1, PHP_INT_MAX);
			$from = $input->requiredDateTime('start');
			$to = $input->requiredDateTime('end');
			$input->throwIfInvalid();
			assert($from !== null && $to !== null);
			return new DataResponse(array_map(
				fn (OccupancyEntry $entry): array => $this->serializer->occupancy($entry),
				$this->service->occupancy($this->userContext->user(), $ids, $from->getTimestamp(), $to->getTimestamp()),
			));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Get a reservation with its series details
	 *
	 * @param int $id ID of the occurrence
	 * @return DataResponse<Http::STATUS_OK, InterspaceReservation, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Reservation returned
	 * 403: Not signed in
	 * 404: Reservation not found or not visible to the user
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/reservations/{id}', requirements: ['id' => '\d+'])]
	public function show(int $id): DataResponse {
		try {
			$user = $this->userContext->user();
			$selected = $this->service->find($id);
			if (!$this->service->canSeeDetails($user, $selected->snapshot)) {
				throw NotFoundException::entity('Reservation', $id);
			}
			return new DataResponse($this->detailed($user, $selected));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		}
	}

	/**
	 * Book resources
	 *
	 * @param list<int> $resourceIds Resources to book; all must belong to the same schedule
	 * @param string $title Title of the reservation
	 * @param string $start Start (ISO 8601 with offset)
	 * @param string $end End (ISO 8601 with offset)
	 * @param string|null $description Description
	 * @param array<string, mixed>|null $recurrence Recurrence rule, e.g. {"type": "weekly", "interval": 1, "weekdays": [1, 3], "count": 10}
	 * @param list<string> $participants Nextcloud user ids taking part
	 * @param list<string> $invitees Nextcloud user ids to invite
	 * @param list<array{email: string, name: string|null}> $guests External guests
	 * @param list<array{id: int, quantity: int}> $accessories Accessories to book for every occurrence
	 * @param list<array{attributeId: int, value: string|bool|null}>|null $attributes Custom attribute values; null keeps the stored ones
	 * @param array{beforeStart: int|null, beforeEnd: int|null}|null $reminders Minutes before start and end to remind everybody involved; leave out to keep the stored ones
	 * @return DataResponse<Http::STATUS_CREATED, InterspaceReservation, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_CONFLICT, InterspaceError, array{}>
	 *
	 * 201: Reservation created; status "pending" if a resource needs approval
	 * 400: Invalid input
	 * 403: Not signed in
	 * 409: Booking rules are broken, see violations
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/reservations')]
	public function create(
		array $resourceIds,
		string $title,
		string $start,
		string $end,
		?string $description = null,
		?array $recurrence = null,
		array $participants = [],
		array $invitees = [],
		array $guests = [],
		array $accessories = [],
		?array $attributes = null,
		?array $reminders = null,
	): DataResponse {
		try {
			$user = $this->userContext->user();
			$input = ReservationInput::fromArray([
				'resourceIds' => $resourceIds, 'title' => $title, 'start' => $start, 'end' => $end,
				'description' => $description, 'recurrence' => $recurrence,
				'participants' => $participants, 'invitees' => $invitees, 'guests' => $guests,
				'accessories' => $accessories, 'attributes' => $attributes, 'reminders' => $reminders,
			]);
			$snapshot = $this->service->create($user, $input);
			return new DataResponse($this->serializer->reservation($snapshot->reservations[0], $snapshot, true, $this->service->attributesFor($user, $snapshot)), Http::STATUS_CREATED);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		} catch (RuleViolationException $e) {
			return $this->ruleViolations($e);
		}
	}

	/**
	 * Change a reservation
	 *
	 * @param int $id ID of the occurrence
	 * @param string $scope "this" (only this occurrence), "future" (this and later ones) or "all"
	 * @param list<int> $resourceIds Resources to book; all must belong to the same schedule
	 * @param string $title Title of the reservation
	 * @param string $start Start (ISO 8601 with offset)
	 * @param string $end End (ISO 8601 with offset)
	 * @param string|null $description Description
	 * @param array<string, mixed>|null $recurrence Recurrence rule; ignored for scope "this"
	 * @param list<string> $participants Nextcloud user ids taking part
	 * @param list<string> $invitees Nextcloud user ids to invite
	 * @param list<array{email: string, name: string|null}> $guests External guests
	 * @param list<array{id: int, quantity: int}> $accessories Accessories to book for every occurrence
	 * @param list<array{attributeId: int, value: string|bool|null}>|null $attributes Custom attribute values; null keeps the stored ones
	 * @param array{beforeStart: int|null, beforeEnd: int|null}|null $reminders Minutes before start and end to remind everybody involved; leave out to keep the stored ones
	 * @return DataResponse<Http::STATUS_OK, InterspaceReservation, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT, InterspaceError, array{}>
	 *
	 * 200: Reservation changed; returns the resulting series
	 * 400: Invalid input or scope
	 * 403: Not the owner or an administrator of the resources
	 * 404: Reservation not found
	 * 409: Booking rules are broken, see violations
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/reservations/{id}', requirements: ['id' => '\d+'])]
	public function update(
		int $id,
		string $scope,
		array $resourceIds,
		string $title,
		string $start,
		string $end,
		?string $description = null,
		?array $recurrence = null,
		array $participants = [],
		array $invitees = [],
		array $guests = [],
		array $accessories = [],
		?array $attributes = null,
		?array $reminders = null,
	): DataResponse {
		try {
			$user = $this->userContext->user();
			$changeScope = $this->scope($scope);
			$input = ReservationInput::fromArray([
				'resourceIds' => $resourceIds, 'title' => $title, 'start' => $start, 'end' => $end,
				'description' => $description, 'recurrence' => $recurrence,
				'participants' => $participants, 'invitees' => $invitees, 'guests' => $guests,
				'accessories' => $accessories, 'attributes' => $attributes, 'reminders' => $reminders,
			]);
			$snapshot = $this->service->update($user, $id, $changeScope, $input);
			return new DataResponse($this->serializer->reservation($snapshot->reservations[0], $snapshot, true, $this->service->attributesFor($user, $snapshot)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		} catch (RuleViolationException $e) {
			return $this->ruleViolations($e);
		}
	}

	/**
	 * Delete a reservation
	 *
	 * @param int $id ID of the occurrence
	 * @param string $scope "this" (only this occurrence), "future" (this and later ones) or "all"
	 * @return DataResponse<Http::STATUS_NO_CONTENT, array{}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 204: Reservation deleted
	 * 400: Invalid scope
	 * 403: Not the owner or an administrator of the resources
	 * 404: Reservation not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/reservations/{id}', requirements: ['id' => '\d+'])]
	public function destroy(int $id, string $scope = 'this'): DataResponse {
		try {
			$this->service->delete($this->userContext->user(), $id, $this->scope($scope));
			return new DataResponse([], Http::STATUS_NO_CONTENT);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * List reservations waiting for the current user's approval
	 *
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceReservation>, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Pending reservations on resources the user administers, oldest request first
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/reservations/pending')]
	public function pending(): DataResponse {
		try {
			$user = $this->userContext->user();
			return new DataResponse(array_values(array_filter(array_map(
				fn (SeriesSnapshot $snapshot): ?array => isset($snapshot->reservations[0]) ? $this->serializer->reservation($snapshot->reservations[0], $snapshot, true, $this->service->attributesFor($user, $snapshot)) : null,
				$this->service->pendingFor($user),
			))));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Check in to an occurrence
	 *
	 * Possible from 15 minutes before the start until the end, on resources that require check-in.
	 *
	 * @param int $id ID of the occurrence
	 * @return DataResponse<Http::STATUS_OK, InterspaceReservation, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT, InterspaceError, array{}>
	 *
	 * 200: Checked in
	 * 403: Not involved in the reservation
	 * 404: Reservation not found
	 * 409: No check-in required, not possible at this time, or already checked in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/reservations/{id}/check-in', requirements: ['id' => '\d+'])]
	public function checkIn(int $id): DataResponse {
		try {
			$user = $this->userContext->user();
			return new DataResponse($this->detailed($user, $this->checkIns->checkIn($user, $id)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ConflictException $e) {
			return $this->conflict($e);
		}
	}

	/**
	 * Check out of an occurrence early, which frees the rest of its time
	 *
	 * @param int $id ID of the occurrence
	 * @return DataResponse<Http::STATUS_OK, InterspaceReservation, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT, InterspaceError, array{}>
	 *
	 * 200: Checked out
	 * 403: Not involved in the reservation
	 * 404: Reservation not found
	 * 409: Not checked in, already checked out or already over
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/reservations/{id}/check-out', requirements: ['id' => '\d+'])]
	public function checkOut(int $id): DataResponse {
		try {
			$user = $this->userContext->user();
			return new DataResponse($this->detailed($user, $this->checkIns->checkOut($user, $id)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ConflictException $e) {
			return $this->conflict($e);
		}
	}

	/**
	 * @return InterspaceReservation
	 */
	private function detailed(IUser $user, SelectedReservation $selected): array {
		return $this->serializer->reservation(
			$selected->reservation,
			$selected->snapshot,
			$this->service->canManage($user, $selected->snapshot),
			$this->service->attributesFor($user, $selected->snapshot),
			$this->checkIns->state($user, $selected->reservation, $selected->snapshot),
		);
	}

	/**
	 * Approve a pending reservation
	 *
	 * @param int $id ID of any occurrence of the series
	 * @return DataResponse<Http::STATUS_OK, InterspaceReservation, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT, InterspaceError, array{}>
	 *
	 * 200: Reservation approved
	 * 403: Not an administrator of the booked resources
	 * 404: Reservation not found
	 * 409: The reservation is not pending
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/reservations/{id}/approve', requirements: ['id' => '\d+'])]
	public function approve(int $id): DataResponse {
		try {
			return new DataResponse($this->decided($id, $this->service->approve($this->userContext->user(), $id)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ConflictException $e) {
			return $this->conflict($e);
		}
	}

	/**
	 * Reject a pending reservation
	 *
	 * @param int $id ID of any occurrence of the series
	 * @param string|null $reason Reason passed on to the requester
	 * @return DataResponse<Http::STATUS_OK, InterspaceReservation, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT, InterspaceError, array{}>
	 *
	 * 200: Reservation rejected
	 * 400: Reason too long
	 * 403: Not an administrator of the booked resources
	 * 404: Reservation not found
	 * 409: The reservation is not pending
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/reservations/{id}/reject', requirements: ['id' => '\d+'])]
	public function reject(int $id, ?string $reason = null): DataResponse {
		try {
			return new DataResponse($this->decided($id, $this->service->reject($this->userContext->user(), $id, $reason)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ConflictException $e) {
			return $this->conflict($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * @return InterspaceReservation
	 */
	private function decided(int $reservationId, SeriesSnapshot $snapshot): array {
		foreach ($snapshot->reservations as $reservation) {
			if ($reservation->getId() === $reservationId) {
				return $this->serializer->reservation($reservation, $snapshot, true, $this->service->attributesFor($this->userContext->user(), $snapshot));
			}
		}
		throw NotFoundException::entity('Reservation', $reservationId);
	}

	/**
	 * @throws ValidationException
	 */
	private function scope(string $key): ChangeScope {
		return ChangeScope::fromKey($key)
			?? throw ValidationException::single('scope', self::CODE_INVALID_SCOPE, 'The scope must be one of: ' . implode(', ', ChangeScope::keys()));
	}
}
