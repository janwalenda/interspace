<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Calendar\IcsBuilder;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Service\CalendarFeedService;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\NotFoundResponse;
use OCP\IRequest;

/**
 * iCalendar downloads and subscription feeds (plain HTTP, not OCS, so calendar clients can use them).
 *
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class CalendarController extends Controller {
	public const BRUTE_FORCE_ACTION = 'interspace_calendar_feed';
	private const FEED_LIMIT = 60;
	private const FEED_PERIOD = 60;

	public function __construct(
		IRequest $request,
		private readonly CalendarFeedService $feeds,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Download a reservation series as .ics
	 *
	 * @param int $id ID of any occurrence of the series
	 * @return DataDownloadResponse<Http::STATUS_OK, 'text/calendar', array{}>|NotFoundResponse<Http::STATUS_NOT_FOUND, array{}>
	 *
	 * 200: iCalendar file
	 * 404: Reservation not found or not visible
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[OpenAPI(OpenAPI::SCOPE_IGNORE)]
	#[FrontpageRoute(verb: 'GET', url: '/reservations/{id}.ics', requirements: ['id' => '\d+'])]
	public function download(int $id): DataDownloadResponse|NotFoundResponse {
		try {
			return new DataDownloadResponse($this->feeds->reservationIcs($this->userContext->user(), $id), "reservation-{$id}.ics", IcsBuilder::CONTENT_TYPE);
		} catch (NotFoundException|ForbiddenException) {
			return new NotFoundResponse();
		}
	}

	/**
	 * Subscription feed for a secret calendar token
	 *
	 * @param string $token Secret token from the calendar token API
	 * @return DataDownloadResponse<Http::STATUS_OK, 'text/calendar', array{}>|NotFoundResponse<Http::STATUS_NOT_FOUND, array{}>
	 *
	 * 200: iCalendar feed
	 * 404: Unknown or revoked token
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[OpenAPI(OpenAPI::SCOPE_IGNORE)]
	#[BruteForceProtection(action: self::BRUTE_FORCE_ACTION)]
	#[AnonRateLimit(limit: self::FEED_LIMIT, period: self::FEED_PERIOD)]
	#[FrontpageRoute(verb: 'GET', url: '/feed/{token}.ics', requirements: ['token' => '[A-Za-z0-9]+'])]
	public function feed(string $token): DataDownloadResponse|NotFoundResponse {
		try {
			return new DataDownloadResponse($this->feeds->feed($token), 'interspace.ics', IcsBuilder::CONTENT_TYPE);
		} catch (NotFoundException) {
			$response = new NotFoundResponse();
			$response->throttle(['action' => self::BRUTE_FORCE_ACTION]);
			return $response;
		}
	}
}
