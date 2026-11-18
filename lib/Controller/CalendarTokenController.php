<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Db\CalendarToken;
use OCA\Interspace\Domain\Enum\CalendarTokenScope;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\CalendarFeedService;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IURLGenerator;

/**
 * Secret tokens for iCalendar subscription feeds of the current user.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceCalendarToken from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class CalendarTokenController extends OCSController {
	use ErrorResponses;

	public const CODE_UNKNOWN_SCOPE = 'unknown_scope';

	public function __construct(
		IRequest $request,
		private readonly CalendarFeedService $feeds,
		private readonly UserContext $userContext,
		private readonly IURLGenerator $urlGenerator,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List the current user's calendar feeds
	 *
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceCalendarToken>, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Feeds with their subscription URLs
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/calendar-tokens')]
	public function index(): DataResponse {
		try {
			return new DataResponse(array_map($this->present(...), $this->feeds->tokensOf($this->userContext->user())));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Create a calendar feed
	 *
	 * @param string $scope "user" for the user's own reservations or "resource" for the occupancy of a resource
	 * @param int|null $resourceId Resource of a "resource" feed
	 * @return DataResponse<Http::STATUS_CREATED, InterspaceCalendarToken, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 201: Feed created; subscribe to the returned URL
	 * 400: Unknown scope or missing resource
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/calendar-tokens')]
	public function create(string $scope, ?int $resourceId = null): DataResponse {
		try {
			$tokenScope = CalendarTokenScope::fromKey($scope)
				?? throw ValidationException::single('scope', self::CODE_UNKNOWN_SCOPE, 'The scope must be one of: ' . implode(', ', CalendarTokenScope::keys()));
			return new DataResponse($this->present($this->feeds->createToken($this->userContext->user(), $tokenScope, $resourceId)), Http::STATUS_CREATED);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Revoke a calendar feed
	 *
	 * @param int $id ID of the token
	 * @return DataResponse<Http::STATUS_NO_CONTENT, array{}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 204: Feed revoked
	 * 403: Not the owner
	 * 404: Token not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/calendar-tokens/{id}', requirements: ['id' => '\d+'])]
	public function destroy(int $id): DataResponse {
		try {
			$this->feeds->revokeToken($this->userContext->user(), $id);
			return new DataResponse([], Http::STATUS_NO_CONTENT);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		}
	}

	/**
	 * @return InterspaceCalendarToken
	 */
	private function present(CalendarToken $token): array {
		return [
			'id' => $token->getId(),
			'scope' => $token->getCalendarTokenScope()->key(),
			'resourceId' => $token->getScopeId(),
			'url' => $this->urlGenerator->linkToRouteAbsolute(Application::APP_ID . '.calendar.feed', ['token' => $token->getToken()]),
			'createdAt' => $token->getCreatedAt(),
		];
	}
}
