<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Db\Area;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\AreaService;
use OCA\Interspace\Service\Input\AreaInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUser;

/**
 * Areas for delegated administration.
 *
 * Administrators of an area may edit it and create sub-areas in it. Moving or deleting an area
 * requires an administrator of its parent, or an Interspace administrator for top-level areas.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceArea from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class AreaController extends OCSController {
	use ErrorResponses;

	public function __construct(
		IRequest $request,
		private readonly AreaService $service,
		private readonly PermissionService $permissions,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List the areas the current user administers
	 *
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceArea>, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Areas ordered by sort order and name
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/areas')]
	public function index(): DataResponse {
		try {
			$user = $this->userContext->user();
			$administered = array_fill_keys($this->permissions->grants($user)->administeredAreaIds(), true);
			return new DataResponse(array_values(array_map(
				fn (Area $area): array => $this->present($user, $area),
				array_filter($this->service->findAll(), static fn (Area $area): bool => isset($administered[$area->getId()])),
			)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Create an area
	 *
	 * @param string $name Name of the area
	 * @param string|null $description Optional description
	 * @param int|null $parentId Parent area, null for a top-level area
	 * @param int $sortOrder Position among its siblings, lower first
	 * @return DataResponse<Http::STATUS_CREATED, InterspaceArea, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 201: Area created
	 * 400: Invalid input, unknown parent or too many levels
	 * 403: Not an administrator of the parent area, or not an Interspace administrator for top-level areas
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/areas')]
	public function create(string $name, ?string $description = null, ?int $parentId = null, int $sortOrder = 0): DataResponse {
		try {
			$user = $this->userContext->user();
			$this->permissions->requireSetUpIn($user, $parentId);
			$area = $this->service->create(AreaInput::fromArray(['name' => $name, 'description' => $description, 'parentId' => $parentId, 'sortOrder' => $sortOrder]));
			return new DataResponse($this->present($user, $area), Http::STATUS_CREATED);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Replace an area
	 *
	 * @param int $id ID of the area
	 * @param string $name Name of the area
	 * @param string|null $description Optional description
	 * @param int|null $parentId Parent area, null for a top-level area; changing it moves the area
	 * @param int $sortOrder Position among its siblings, lower first
	 * @return DataResponse<Http::STATUS_OK, InterspaceArea, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Area updated
	 * 400: Invalid input, unknown parent, a cycle or too many levels
	 * 403: Not an administrator of the area, or of the old and new parent when moving it
	 * 404: Area not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/areas/{id}', requirements: ['id' => '\d+'])]
	public function update(int $id, string $name, ?string $description = null, ?int $parentId = null, int $sortOrder = 0): DataResponse {
		try {
			$area = $this->service->find($id);
			$user = $this->userContext->user();
			$this->permissions->requireAreaAdmin($user, $id);
			if ($parentId !== $area->getParentId()) {
				$this->permissions->requireSetUpIn($user, $area->getParentId());
				$this->permissions->requireSetUpIn($user, $parentId);
			}
			$area = $this->service->update($id, AreaInput::fromArray(['name' => $name, 'description' => $description, 'parentId' => $parentId, 'sortOrder' => $sortOrder]));
			return new DataResponse($this->present($user, $area));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		}
	}

	/**
	 * Delete an area without sub-areas and schedules
	 *
	 * @param int $id ID of the area
	 * @return DataResponse<Http::STATUS_NO_CONTENT, array{}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT, InterspaceError, array{}>
	 *
	 * 204: Area deleted
	 * 403: Not an administrator of the parent area, or not an Interspace administrator for top-level areas
	 * 404: Area not found
	 * 409: The area still has sub-areas or schedules
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/areas/{id}', requirements: ['id' => '\d+'])]
	public function destroy(int $id): DataResponse {
		try {
			$this->permissions->requireSetUpIn($this->userContext->user(), $this->service->find($id)->getParentId());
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

	/**
	 * @return InterspaceArea
	 */
	private function present(IUser $user, Area $area): array {
		return [
			'id' => $area->getId(),
			'parentId' => $area->getParentId(),
			'name' => $area->getName(),
			'description' => $area->getDescription(),
			'sortOrder' => $area->getSortOrder(),
			'canEdit' => $this->permissions->isAreaAdmin($user, $area->getId()),
			'canDelete' => $this->permissions->maySetUpIn($user, $area->getParentId()),
		];
	}
}
