<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Controller\Serializer\ResourceSerializer;
use OCA\Interspace\Db\ResourceGroup;
use OCA\Interspace\Db\ResourceType;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ResourceCatalogService;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * Resource types and resource groups. Reading is open to signed-in users; changes require an
 * Interspace administrator.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceResourceType from ResponseDefinitions
 * @psalm-import-type InterspaceResourceGroup from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class ResourceCatalogController extends OCSController {
	use ErrorResponses;

	public function __construct(
		IRequest $request,
		private readonly ResourceCatalogService $catalog,
		private readonly PermissionService $permissions,
		private readonly ResourceSerializer $serializer,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List resource types
	 *
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceResourceType>, array{}>
	 *
	 * 200: Resource types ordered by name
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/resource-types')]
	public function types(): DataResponse {
		return new DataResponse(array_map(fn (ResourceType $type): array => $this->serializer->type($type), $this->catalog->types()));
	}

	/**
	 * Create a resource type
	 *
	 * @param string $name Name of the type
	 * @param string|null $description Description
	 * @return DataResponse<Http::STATUS_CREATED, InterspaceResourceType, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 201: Resource type created
	 * 400: Invalid input
	 * 403: Not an Interspace administrator
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/resource-types')]
	public function createType(string $name, ?string $description = null): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			return new DataResponse($this->serializer->type($this->catalog->createType($name, $description)), Http::STATUS_CREATED);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Update a resource type
	 *
	 * @param int $id ID of the type
	 * @param string $name Name of the type
	 * @param string|null $description Description
	 * @return DataResponse<Http::STATUS_OK, InterspaceResourceType, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Resource type updated
	 * 400: Invalid input
	 * 403: Not an Interspace administrator
	 * 404: Resource type not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/resource-types/{id}', requirements: ['id' => '\d+'])]
	public function updateType(int $id, string $name, ?string $description = null): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			return new DataResponse($this->serializer->type($this->catalog->updateType($id, $name, $description)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Delete an unused resource type
	 *
	 * @param int $id ID of the type
	 * @return DataResponse<Http::STATUS_NO_CONTENT, array{}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT, InterspaceError, array{}>
	 *
	 * 204: Resource type deleted
	 * 403: Not an Interspace administrator
	 * 404: Resource type not found
	 * 409: Resources still use the type
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/resource-types/{id}', requirements: ['id' => '\d+'])]
	public function destroyType(int $id): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$this->catalog->deleteType($id);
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
	 * List resource groups
	 *
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceResourceGroup>, array{}>
	 *
	 * 200: Resource groups ordered by name; parentId describes the tree
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/resource-groups')]
	public function groups(): DataResponse {
		return new DataResponse(array_map(fn (ResourceGroup $group): array => $this->serializer->group($group), $this->catalog->groups()));
	}

	/**
	 * Create a resource group
	 *
	 * @param string $name Name of the group
	 * @param int|null $parentId Parent group
	 * @return DataResponse<Http::STATUS_CREATED, InterspaceResourceGroup, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 201: Resource group created
	 * 400: Invalid input or unknown parent
	 * 403: Not an Interspace administrator
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/resource-groups')]
	public function createGroup(string $name, ?int $parentId = null): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			return new DataResponse($this->serializer->group($this->catalog->createGroup($name, $parentId)), Http::STATUS_CREATED);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Update a resource group
	 *
	 * @param int $id ID of the group
	 * @param string $name Name of the group
	 * @param int|null $parentId Parent group; must not be the group itself or a subgroup
	 * @return DataResponse<Http::STATUS_OK, InterspaceResourceGroup, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Resource group updated
	 * 400: Invalid input, unknown parent or cycle
	 * 403: Not an Interspace administrator
	 * 404: Resource group not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/resource-groups/{id}', requirements: ['id' => '\d+'])]
	public function updateGroup(int $id, string $name, ?int $parentId = null): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			return new DataResponse($this->serializer->group($this->catalog->updateGroup($id, $name, $parentId)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Delete an empty resource group
	 *
	 * @param int $id ID of the group
	 * @return DataResponse<Http::STATUS_NO_CONTENT, array{}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT, InterspaceError, array{}>
	 *
	 * 204: Resource group deleted
	 * 403: Not an Interspace administrator
	 * 404: Resource group not found
	 * 409: The group contains resources or subgroups
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/resource-groups/{id}', requirements: ['id' => '\d+'])]
	public function destroyGroup(int $id): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$this->catalog->deleteGroup($id);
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
