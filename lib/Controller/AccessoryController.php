<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Controller\Serializer\AccessorySerializer;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\AccessoryDetails;
use OCA\Interspace\Service\AccessoryService;
use OCA\Interspace\Service\Input\AccessoryInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * Accessories such as projectors, booked together with resources. Reading is open to signed-in
 * users; changes require an Interspace administrator.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceAccessory from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class AccessoryController extends OCSController {
	use ErrorResponses;

	public function __construct(
		IRequest $request,
		private readonly AccessoryService $service,
		private readonly PermissionService $permissions,
		private readonly AccessorySerializer $serializer,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List accessories
	 *
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceAccessory>, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Accessories ordered by name
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/accessories')]
	public function index(): DataResponse {
		try {
			$this->userContext->user();
			return new DataResponse(array_map(fn (AccessoryDetails $a): array => $this->serializer->accessory($a), $this->service->list()));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Create an accessory
	 *
	 * @param string $name Name, e.g. "Projector"
	 * @param string|null $description Description
	 * @param int|null $quantity Number in stock; null means unlimited
	 * @param list<array{resourceId: int, minQuantity?: int|null, maxQuantity?: int|null}> $resources Resources it goes with, with quantity limits per reservation; empty means every resource
	 * @return DataResponse<Http::STATUS_CREATED, InterspaceAccessory, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 201: Accessory created
	 * 400: Invalid input
	 * 403: Not an Interspace administrator
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/accessories')]
	public function create(string $name, ?string $description = null, ?int $quantity = null, array $resources = []): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$input = AccessoryInput::fromArray(['name' => $name, 'description' => $description, 'quantity' => $quantity, 'resources' => $resources]);
			return new DataResponse($this->serializer->accessory($this->service->create($input)), Http::STATUS_CREATED);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Update an accessory
	 *
	 * @param int $id ID of the accessory
	 * @param string $name Name, e.g. "Projector"
	 * @param string|null $description Description
	 * @param int|null $quantity Number in stock; null means unlimited
	 * @param list<array{resourceId: int, minQuantity?: int|null, maxQuantity?: int|null}> $resources Resources it goes with, with quantity limits per reservation; empty means every resource
	 * @return DataResponse<Http::STATUS_OK, InterspaceAccessory, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Accessory updated; existing reservations keep their quantities
	 * 400: Invalid input
	 * 403: Not an Interspace administrator
	 * 404: Accessory not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/accessories/{id}', requirements: ['id' => '\d+'])]
	public function update(int $id, string $name, ?string $description = null, ?int $quantity = null, array $resources = []): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$input = AccessoryInput::fromArray(['name' => $name, 'description' => $description, 'quantity' => $quantity, 'resources' => $resources]);
			return new DataResponse($this->serializer->accessory($this->service->update($id, $input)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Delete an accessory
	 *
	 * @param int $id ID of the accessory
	 * @return DataResponse<Http::STATUS_NO_CONTENT, array{}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 204: Accessory deleted; reservations that booked it keep their resources
	 * 403: Not an Interspace administrator
	 * 404: Accessory not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/accessories/{id}', requirements: ['id' => '\d+'])]
	public function destroy(int $id): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$this->service->delete($id);
			return new DataResponse([], Http::STATUS_NO_CONTENT);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		}
	}
}
