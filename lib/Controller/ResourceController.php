<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Controller\Serializer\ResourceSerializer;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\Permission;
use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\AttributeService;
use OCA\Interspace\Service\Input\PermissionInput;
use OCA\Interspace\Service\Input\ResourceInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ResourceService;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUser;

/**
 * Bookable resources and their permission entries.
 *
 * Users only see resources they may view. Creating and deleting requires an administrator of the
 * schedule; updating and managing permissions requires an administrator of the resource.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceResource from ResponseDefinitions
 * @psalm-import-type InterspacePermission from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class ResourceController extends OCSController {
	use ErrorResponses;

	public function __construct(
		IRequest $request,
		private readonly ResourceService $service,
		private readonly PermissionService $permissions,
		private readonly ResourceSerializer $serializer,
		private readonly AttributeService $attributes,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List the resources visible to the current user
	 *
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceResource>, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Resources ordered by sort order and name
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/resources')]
	public function index(): DataResponse {
		try {
			$user = $this->userContext->user();
			$resources = array_values(array_filter($this->service->findAll(), fn (BookableResource $r): bool => $this->permissions->canView($user, $r)));
			$values = $this->attributes->valuesOf(AttributeEntity::Resource, array_map(static fn (BookableResource $r): int => $r->getId(), $resources));
			return new DataResponse(array_map(fn (BookableResource $r): array => $this->present($user, $r, $values[$r->getId()] ?? []), $resources));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Get a resource
	 *
	 * @param int $id ID of the resource
	 * @return DataResponse<Http::STATUS_OK, InterspaceResource, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Resource returned
	 * 403: Not signed in
	 * 404: Resource not found or not visible
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/resources/{id}', requirements: ['id' => '\d+'])]
	public function show(int $id): DataResponse {
		try {
			$user = $this->userContext->user();
			return new DataResponse($this->present($user, $this->visible($user, $id)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		}
	}

	/**
	 * Create a resource
	 *
	 * @param int $scheduleId Schedule the resource belongs to
	 * @param string $name Name of the resource
	 * @param int|null $typeId Resource type
	 * @param int|null $groupId Resource group
	 * @param string|null $description Description
	 * @param string|null $location Location, e.g. building and floor
	 * @param string|null $status One of "available", "unavailable", "hidden" (default "available")
	 * @param string|null $statusReason Reason shown for the status
	 * @param int|null $minDuration Minimum duration in minutes
	 * @param int|null $maxDuration Maximum duration in minutes
	 * @param int|null $minNotice Minimum notice in minutes
	 * @param int|null $maxNotice Maximum notice in minutes
	 * @param int|null $bufferTime Buffer before and after reservations in minutes
	 * @param int|null $maxParticipants Maximum participants besides the owner
	 * @param bool $allowMultiDay Whether reservations may span several days
	 * @param bool $requiresApproval Whether reservations need approval by an administrator
	 * @param bool $requiresCheckIn Whether people have to check in to their reservations
	 * @param int|null $autoReleaseAfter Minutes after the start to release reservations nobody checked in to
	 * @param string|null $color Display color like #0082c9
	 * @param int|null $sortOrder Position in lists
	 * @param list<array{attributeId: int, value: string|bool|null}>|null $attributes Custom attribute values
	 * @return DataResponse<Http::STATUS_CREATED, InterspaceResource, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 201: Resource created
	 * 400: Invalid input
	 * 403: Not an administrator of the schedule
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/resources')]
	public function create(
		int $scheduleId,
		string $name,
		?int $typeId = null,
		?int $groupId = null,
		?string $description = null,
		?string $location = null,
		?string $status = null,
		?string $statusReason = null,
		?int $minDuration = null,
		?int $maxDuration = null,
		?int $minNotice = null,
		?int $maxNotice = null,
		?int $bufferTime = null,
		?int $maxParticipants = null,
		bool $allowMultiDay = false,
		bool $requiresApproval = false,
		?string $color = null,
		?int $sortOrder = null,
		?array $attributes = null,
		bool $requiresCheckIn = false,
		?int $autoReleaseAfter = null,
	): DataResponse {
		try {
			$user = $this->userContext->user();
			$this->permissions->requireScheduleAdmin($user, $scheduleId);
			$input = ResourceInput::fromArray([
				'scheduleId' => $scheduleId, 'name' => $name, 'typeId' => $typeId, 'groupId' => $groupId,
				'description' => $description, 'location' => $location, 'status' => $status, 'statusReason' => $statusReason,
				'minDuration' => $minDuration, 'maxDuration' => $maxDuration, 'minNotice' => $minNotice, 'maxNotice' => $maxNotice,
				'bufferTime' => $bufferTime, 'maxParticipants' => $maxParticipants, 'allowMultiDay' => $allowMultiDay,
				'requiresApproval' => $requiresApproval, 'color' => $color, 'sortOrder' => $sortOrder,
				'requiresCheckIn' => $requiresCheckIn, 'autoReleaseAfter' => $autoReleaseAfter,
			]);
			return new DataResponse($this->present($user, $this->service->create($input, $attributes)), Http::STATUS_CREATED);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Replace a resource
	 *
	 * Moving a resource to another schedule also requires administration of the target schedule.
	 *
	 * @param int $id ID of the resource
	 * @param int $scheduleId Schedule the resource belongs to
	 * @param string $name Name of the resource
	 * @param int|null $typeId Resource type
	 * @param int|null $groupId Resource group
	 * @param string|null $description Description
	 * @param string|null $location Location, e.g. building and floor
	 * @param string|null $status One of "available", "unavailable", "hidden" (default "available")
	 * @param string|null $statusReason Reason shown for the status
	 * @param int|null $minDuration Minimum duration in minutes
	 * @param int|null $maxDuration Maximum duration in minutes
	 * @param int|null $minNotice Minimum notice in minutes
	 * @param int|null $maxNotice Maximum notice in minutes
	 * @param int|null $bufferTime Buffer before and after reservations in minutes
	 * @param int|null $maxParticipants Maximum participants besides the owner
	 * @param bool $allowMultiDay Whether reservations may span several days
	 * @param bool $requiresApproval Whether reservations need approval by an administrator
	 * @param bool $requiresCheckIn Whether people have to check in to their reservations
	 * @param int|null $autoReleaseAfter Minutes after the start to release reservations nobody checked in to
	 * @param string|null $color Display color like #0082c9
	 * @param int|null $sortOrder Position in lists
	 * @param list<array{attributeId: int, value: string|bool|null}>|null $attributes Custom attribute values; null keeps the stored ones
	 * @return DataResponse<Http::STATUS_OK, InterspaceResource, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Resource updated
	 * 400: Invalid input
	 * 403: Not an administrator of the resource
	 * 404: Resource not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/resources/{id}', requirements: ['id' => '\d+'])]
	public function update(
		int $id,
		int $scheduleId,
		string $name,
		?int $typeId = null,
		?int $groupId = null,
		?string $description = null,
		?string $location = null,
		?string $status = null,
		?string $statusReason = null,
		?int $minDuration = null,
		?int $maxDuration = null,
		?int $minNotice = null,
		?int $maxNotice = null,
		?int $bufferTime = null,
		?int $maxParticipants = null,
		bool $allowMultiDay = false,
		bool $requiresApproval = false,
		?string $color = null,
		?int $sortOrder = null,
		?array $attributes = null,
		bool $requiresCheckIn = false,
		?int $autoReleaseAfter = null,
	): DataResponse {
		try {
			$user = $this->userContext->user();
			$resource = $this->service->find($id);
			$this->permissions->requireResourceAdmin($user, $resource);
			if ($scheduleId !== $resource->getScheduleId()) {
				$this->permissions->requireScheduleAdmin($user, $scheduleId);
			}
			$input = ResourceInput::fromArray([
				'scheduleId' => $scheduleId, 'name' => $name, 'typeId' => $typeId, 'groupId' => $groupId,
				'description' => $description, 'location' => $location, 'status' => $status, 'statusReason' => $statusReason,
				'minDuration' => $minDuration, 'maxDuration' => $maxDuration, 'minNotice' => $minNotice, 'maxNotice' => $maxNotice,
				'bufferTime' => $bufferTime, 'maxParticipants' => $maxParticipants, 'allowMultiDay' => $allowMultiDay,
				'requiresApproval' => $requiresApproval, 'color' => $color, 'sortOrder' => $sortOrder,
				'requiresCheckIn' => $requiresCheckIn, 'autoReleaseAfter' => $autoReleaseAfter,
			]);
			return new DataResponse($this->present($user, $this->service->update($id, $input, $attributes)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Delete a resource that was never booked
	 *
	 * @param int $id ID of the resource
	 * @return DataResponse<Http::STATUS_NO_CONTENT, array{}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT, InterspaceError, array{}>
	 *
	 * 204: Resource deleted
	 * 403: Not an administrator of the schedule
	 * 404: Resource not found
	 * 409: The resource has reservations
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/resources/{id}', requirements: ['id' => '\d+'])]
	public function destroy(int $id): DataResponse {
		try {
			$resource = $this->service->find($id);
			$this->permissions->requireScheduleAdmin($this->userContext->user(), $resource->getScheduleId());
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
	 * Get the permission entries of a resource
	 *
	 * An empty list means every signed-in user may book the resource.
	 *
	 * @param int $id ID of the resource
	 * @return DataResponse<Http::STATUS_OK, list<InterspacePermission>, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Permission entries
	 * 403: Not an administrator of the resource
	 * 404: Resource not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/resources/{id}/permissions', requirements: ['id' => '\d+'])]
	public function permissions(int $id): DataResponse {
		try {
			$this->permissions->requireResourceAdmin($this->userContext->user(), $this->service->find($id));
			return new DataResponse($this->presentPermissions($this->service->permissions($id)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		}
	}

	/**
	 * Replace the permission entries of a resource
	 *
	 * @param int $id ID of the resource
	 * @param list<array{type: string, id: string, level: string}> $permissions Entries with type "user" or "group" and level "view" or "book"
	 * @return DataResponse<Http::STATUS_OK, list<InterspacePermission>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Permission entries replaced
	 * 400: Invalid entries or unknown users and groups
	 * 403: Not an administrator of the resource
	 * 404: Resource not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/resources/{id}/permissions', requirements: ['id' => '\d+'])]
	public function setPermissions(int $id, array $permissions): DataResponse {
		try {
			$this->permissions->requireResourceAdmin($this->userContext->user(), $this->service->find($id));
			$entries = PermissionInput::listFromArray(['permissions' => $permissions]);
			return new DataResponse($this->presentPermissions($this->service->setPermissions($id, $entries)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * @throws NotFoundException also for resources the user may not view
	 */
	private function visible(IUser $user, int $id): BookableResource {
		$resource = $this->service->find($id);
		if (!$this->permissions->canView($user, $resource)) {
			throw NotFoundException::entity('Resource', $id);
		}
		return $resource;
	}

	/**
	 * @param array<int, string>|null $values stored attribute values; loaded when null
	 * @return InterspaceResource
	 */
	private function present(IUser $user, BookableResource $resource, ?array $values = null): array {
		$isAdmin = $this->permissions->isResourceAdmin($user, $resource);
		$values ??= $this->attributes->valuesOf(AttributeEntity::Resource, [$resource->getId()])[$resource->getId()] ?? [];
		return $this->serializer->resource($resource, $this->permissions->accessLevel($user, $resource), $isAdmin, $this->attributes->present(AttributeEntity::Resource, $values, $isAdmin));
	}

	/**
	 * @param list<Permission> $permissions
	 * @return list<InterspacePermission>
	 */
	private function presentPermissions(array $permissions): array {
		return array_map(fn (Permission $permission): array => $this->serializer->permission($permission), $permissions);
	}
}
