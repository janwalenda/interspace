<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Db\WaitlistRequest;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\Input\WaitlistInput;
use OCA\Interspace\Service\UserContext;
use OCA\Interspace\Service\WaitlistService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * The current user's waitlist: booked times they want to be told about once they are free.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceWaitlistEntry from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class WaitlistController extends OCSController {
	use ErrorResponses;

	public function __construct(
		IRequest $request,
		private readonly WaitlistService $waitlist,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List the times the current user waits for
	 *
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceWaitlistEntry>, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Times that have not started, ordered by start
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/waitlist')]
	public function index(): DataResponse {
		try {
			return new DataResponse(array_map(self::present(...), $this->waitlist->requestsOf($this->userContext->user())));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Wait for a booked time and get a mail once it is free
	 *
	 * @param int $resourceId ID of the resource
	 * @param string $start Start (ISO 8601)
	 * @param string $end End (ISO 8601)
	 * @return DataResponse<Http::STATUS_OK, InterspaceWaitlistEntry, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Waiting; joining again for the same time returns the same entry
	 * 400: Invalid times, the time has started or is free, or too many entries
	 * 403: The user may not book the resource
	 * 404: Resource not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/waitlist')]
	public function create(int $resourceId, string $start, string $end): DataResponse {
		try {
			$input = WaitlistInput::fromArray(['resourceId' => $resourceId, 'start' => $start, 'end' => $end]);
			return new DataResponse(self::present($this->waitlist->join($this->userContext->user(), $input)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Stop waiting for a time
	 *
	 * @param int $id ID of the entry
	 * @return DataResponse<Http::STATUS_NO_CONTENT, array{}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 204: Removed
	 * 403: Not signed in
	 * 404: Entry not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/waitlist/{id}', requirements: ['id' => '\d+'])]
	public function destroy(int $id): DataResponse {
		try {
			$this->waitlist->leave($this->userContext->user(), $id);
			return new DataResponse([], Http::STATUS_NO_CONTENT);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		}
	}

	/**
	 * @return InterspaceWaitlistEntry
	 */
	private static function present(WaitlistRequest $request): array {
		return [
			'id' => $request->getId(),
			'resourceId' => $request->getResourceId(),
			'start' => self::time($request->getStartsAt()),
			'end' => self::time($request->getEndsAt()),
			'createdAt' => self::time($request->getCreatedAt()),
		];
	}

	private static function time(int $timestamp): string {
		return (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM);
	}
}
