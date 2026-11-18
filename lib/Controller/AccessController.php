<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Db\AdminAssignment;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\Input\InputReader;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * The current user's role and the administrator groups of Interspace.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceMe from ResponseDefinitions
 * @psalm-import-type InterspaceAdminGroups from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class AccessController extends OCSController {
	use ErrorResponses;

	public const CODE_UNKNOWN_SCOPE = 'unknown_scope';

	public function __construct(
		IRequest $request,
		private readonly PermissionService $permissions,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Get the current user's role in Interspace
	 *
	 * @return DataResponse<Http::STATUS_OK, InterspaceMe, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Role of the current user
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/me')]
	public function me(): DataResponse {
		try {
			$user = $this->userContext->user();
			return new DataResponse(['userId' => $user->getUID(), 'isAppAdmin' => $this->permissions->isAppAdmin($user)]);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Get the administrator groups of a scope
	 *
	 * @param string $scope One of "app", "schedule" or "resource"
	 * @param int|null $scopeId Schedule or resource id; required unless the scope is "app"
	 * @return DataResponse<Http::STATUS_OK, InterspaceAdminGroups, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Administrator groups
	 * 400: Unknown scope
	 * 403: Not an Interspace administrator
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/admins/{scope}')]
	public function adminGroups(string $scope, ?int $scopeId = null): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$adminScope = $this->scope($scope);
			return new DataResponse($this->groupsResponse($adminScope, $scopeId, $this->permissions->adminAssignments($adminScope, $scopeId)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Replace the administrator groups of a scope
	 *
	 * @param string $scope One of "app", "schedule" or "resource"
	 * @param list<string> $groups Nextcloud group ids
	 * @param int|null $scopeId Schedule or resource id; required unless the scope is "app"
	 * @return DataResponse<Http::STATUS_OK, InterspaceAdminGroups, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Administrator groups replaced
	 * 400: Unknown scope or group
	 * 403: Not an Interspace administrator
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/admins/{scope}')]
	public function setAdminGroups(string $scope, array $groups, ?int $scopeId = null): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$adminScope = $this->scope($scope);
			return new DataResponse($this->groupsResponse($adminScope, $scopeId, $this->permissions->setAdminGroups($adminScope, $scopeId, $groups)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * @throws ValidationException
	 */
	private function scope(string $key): AdminScope {
		$scope = AdminScope::fromKey($key);
		if ($scope === null) {
			throw ValidationException::single('scope', self::CODE_UNKNOWN_SCOPE, 'The scope must be "app", "schedule" or "resource"');
		}
		if ($scope->needsScopeId() && ($this->request->getParam('scopeId') === null)) {
			throw ValidationException::single('scopeId', InputReader::CODE_REQUIRED, 'A schedule or resource id is required for this scope');
		}
		return $scope;
	}

	/**
	 * @param list<AdminAssignment> $assignments
	 * @return InterspaceAdminGroups
	 */
	private function groupsResponse(AdminScope $scope, ?int $scopeId, array $assignments): array {
		return [
			'scope' => $scope->key(),
			'scopeId' => $scope->needsScopeId() ? $scopeId : null,
			'groups' => array_map(static fn (AdminAssignment $a): string => $a->getGroupId(), $assignments),
		];
	}
}
