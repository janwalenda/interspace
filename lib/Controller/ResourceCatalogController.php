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
use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\AttributeService;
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
		private readonly AttributeService $attributes,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List resource types
	 *
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceResourceType>, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Resource types ordered by name
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/resource-types')]
	public function types(): DataResponse {
		try {
			$types = $this->catalog->types();
			$values = $this->attributes->valuesOf(AttributeEntity::ResourceType, array_map(static fn (ResourceType $type): int => $type->getId(), $types));
			$isAdmin = $this->permissions->isAppAdmin($this->userContext->user());
			return new DataResponse(array_map(fn (ResourceType $type): array => $this->presentType($type, $isAdmin, $values[$type->getId()] ?? []), $types));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Create a resource type
	 *
	 * @param string $name Name of the type
	 * @param string|null $description Description
	 * @param list<array{attributeId: int, value: string|bool|null}>|null $attributes Custom attribute values
	 * @return DataResponse<Http::STATUS_CREATED, InterspaceResourceType, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 201: Resource type created
	 * 400: Invalid input
	 * 403: Not an Interspace administrator
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/resource-types')]
	public function createType(string $name, ?string $description = null, ?array $attributes = null): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$type = $this->catalog->createType($name, $description, $attributes);
			return new DataResponse($this->presentType($type, true), Http::STATUS_CREATED);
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
	 * @param list<array{attributeId: int, value: string|bool|null}>|null $attributes Custom attribute values; null keeps the stored ones
	 * @return DataResponse<Http::STATUS_OK, InterspaceResourceType, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Resource type updated
	 * 400: Invalid input
	 * 403: Not an Interspace administrator
	 * 404: Resource type not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/resource-types/{id}', requirements: ['id' => '\d+'])]
	public function updateType(int $id, string $name, ?string $description = null, ?array $attributes = null): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			return new DataResponse($this->presentType($this->catalog->updateType($id, $name, $description, $attributes), true));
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

	/**
	 * @param array<int, string>|null $values stored attribute values; loaded when null
	 * @return InterspaceResourceType
	 */
	private function presentType(ResourceType $type, bool $isAdmin, ?array $values = null): array {
		$values ??= $this->attributes->valuesOf(AttributeEntity::ResourceType, [$type->getId()])[$type->getId()] ?? [];
		return $this->serializer->type($type, $this->attributes->present(AttributeEntity::ResourceType, $values, $isAdmin));
	}
}
