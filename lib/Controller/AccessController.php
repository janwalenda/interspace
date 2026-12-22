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
use OCA\Interspace\Domain\Enum\PrincipalType;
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
use OCP\IUserManager;

/**
 * The current user's role and the administrators of Interspace, its areas, schedules and resources.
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
		private readonly IUserManager $userManager,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Get the current user's role in Interspace and what they administer
	 *
	 * Schedules include those administered through an area or the app. Resources lists only
	 * resources administered directly; the resources of administered schedules are not repeated.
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
			$grants = $this->permissions->grants($user);
			return new DataResponse([
				'userId' => $user->getUID(),
				'isAppAdmin' => $grants->app,
				'canManage' => $grants->administersAnything(),
				'areas' => $grants->administeredAreaIds(),
				'schedules' => $this->permissions->administeredScheduleIds($user),
				'resources' => $grants->directResourceIds(),
			]);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Get the administrators of a scope
	 *
	 * @param string $scope One of "app", "area", "schedule" or "resource"
	 * @param int|null $scopeId Area, schedule or resource id; required unless the scope is "app"
	 * @return DataResponse<Http::STATUS_OK, InterspaceAdminGroups, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Administrators
	 * 400: Unknown scope
	 * 403: Not an administrator of the scope or one of its parents
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/admins/{scope}')]
	public function admins(string $scope, ?int $scopeId = null): DataResponse {
		try {
			$adminScope = $this->scope($scope, $scopeId);
			$this->permissions->requireScopeAdmin($this->userContext->user(), $adminScope, $scopeId);
			return new DataResponse($this->adminsResponse($adminScope, $scopeId, $this->permissions->adminAssignments($adminScope, $scopeId)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Replace the administrators of a scope
	 *
	 * @param string $scope One of "app", "area", "schedule" or "resource"
	 * @param list<string> $groups Nextcloud group ids
	 * @param int|null $scopeId Area, schedule or resource id; required unless the scope is "app"
	 * @param list<string> $users Nextcloud user ids
	 * @return DataResponse<Http::STATUS_OK, InterspaceAdminGroups, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Administrators replaced
	 * 400: Unknown scope, group or user
	 * 403: Not an administrator of the scope or one of its parents
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/admins/{scope}')]
	public function setAdmins(string $scope, array $groups, ?int $scopeId = null, array $users = []): DataResponse {
		try {
			$adminScope = $this->scope($scope, $scopeId);
			$user = $this->userContext->user();
			$this->permissions->requireScopeAdmin($user, $adminScope, $scopeId);
			return new DataResponse($this->adminsResponse($adminScope, $scopeId, $this->permissions->setAdmins($adminScope, $scopeId, $groups, $users, $user)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * @throws ValidationException
	 */
	private function scope(string $key, ?int $scopeId): AdminScope {
		$scope = AdminScope::fromKey($key);
		if ($scope === null) {
			throw ValidationException::single('scope', self::CODE_UNKNOWN_SCOPE, 'The scope must be "app", "area", "schedule" or "resource"');
		}
		if ($scope->needsScopeId() && $scopeId === null) {
			throw ValidationException::single('scopeId', InputReader::CODE_REQUIRED, 'An area, schedule or resource id is required for this scope');
		}
		return $scope;
	}

	/**
	 * @param list<AdminAssignment> $assignments
	 * @return InterspaceAdminGroups
	 */
	private function adminsResponse(AdminScope $scope, ?int $scopeId, array $assignments): array {
		$groups = [];
		$users = [];
		foreach ($assignments as $assignment) {
			$id = $assignment->getPrincipalId();
			if ($assignment->getPrincipalTypeEnum() === PrincipalType::Group) {
				$groups[] = $id;
			} else {
				$users[] = ['id' => $id, 'displayName' => $this->userManager->getDisplayName($id) ?? $id];
			}
		}
		return [
			'scope' => $scope->key(),
			'scopeId' => $scope->needsScopeId() ? $scopeId : null,
			'groups' => $groups,
			'users' => $users,
		];
	}
}
