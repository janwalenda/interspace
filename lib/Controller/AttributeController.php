<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Controller\Serializer\AttributeSerializer;
use OCA\Interspace\Db\Attribute;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\AttributeService;
use OCA\Interspace\Service\Input\AttributeInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\UserContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * Custom attributes of reservations, resources and resource types. Reading the definitions is
 * open to signed-in users; changes require an Interspace administrator.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 * @psalm-import-type InterspaceAttribute from ResponseDefinitions
 * @psalm-api actions are invoked by the Nextcloud router
 */
final class AttributeController extends OCSController {
	use ErrorResponses;

	public function __construct(
		IRequest $request,
		private readonly AttributeService $service,
		private readonly PermissionService $permissions,
		private readonly AttributeSerializer $serializer,
		private readonly UserContext $userContext,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List custom attributes
	 *
	 * @return DataResponse<Http::STATUS_OK, list<InterspaceAttribute>, array{}>|DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 200: Attributes ordered by entity, sort order and label
	 * 403: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/attributes')]
	public function index(): DataResponse {
		try {
			$this->userContext->user();
			return new DataResponse(array_map(fn (Attribute $a): array => $this->serializer->attribute($a), $this->service->list()));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		}
	}

	/**
	 * Create a custom attribute
	 *
	 * @param string $entity "reservation", "resource" or "resource_type"
	 * @param string $type "text", "multiline", "select", "checkbox" or "date"
	 * @param string $label Label shown next to the field
	 * @param bool $required Whether a value is required
	 * @param string|null $pattern Regular expression the value must match (text and multiline only)
	 * @param list<string> $options Choices of a select attribute
	 * @param bool $adminOnly Only administrators see and change the value
	 * @param int $sortOrder Position among the attributes of the entity
	 * @return DataResponse<Http::STATUS_CREATED, InterspaceAttribute, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 *
	 * 201: Attribute created
	 * 400: Invalid input
	 * 403: Not an Interspace administrator
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/attributes')]
	public function create(string $entity, string $type, string $label, bool $required = false, ?string $pattern = null, array $options = [], bool $adminOnly = false, int $sortOrder = 0): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$input = AttributeInput::fromArray(compact('entity', 'type', 'label', 'required', 'pattern', 'options', 'adminOnly', 'sortOrder'));
			return new DataResponse($this->serializer->attribute($this->service->create($input)), Http::STATUS_CREATED);
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Update a custom attribute
	 *
	 * @param int $id ID of the attribute
	 * @param string $entity "reservation", "resource" or "resource_type"; cannot change
	 * @param string $type "text", "multiline", "select", "checkbox" or "date"
	 * @param string $label Label shown next to the field
	 * @param bool $required Whether a value is required
	 * @param string|null $pattern Regular expression the value must match (text and multiline only)
	 * @param list<string> $options Choices of a select attribute
	 * @param bool $adminOnly Only administrators see and change the value
	 * @param int $sortOrder Position among the attributes of the entity
	 * @return DataResponse<Http::STATUS_OK, InterspaceAttribute, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 200: Attribute updated; stored values are kept and checked again on their next change
	 * 400: Invalid input
	 * 403: Not an Interspace administrator
	 * 404: Attribute not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/attributes/{id}', requirements: ['id' => '\d+'])]
	public function update(int $id, string $entity, string $type, string $label, bool $required = false, ?string $pattern = null, array $options = [], bool $adminOnly = false, int $sortOrder = 0): DataResponse {
		try {
			$this->permissions->requireAppAdmin($this->userContext->user());
			$input = AttributeInput::fromArray(compact('entity', 'type', 'label', 'required', 'pattern', 'options', 'adminOnly', 'sortOrder'));
			return new DataResponse($this->serializer->attribute($this->service->update($id, $input)));
		} catch (ForbiddenException $e) {
			return $this->forbidden($e);
		} catch (NotFoundException $e) {
			return $this->notFound($e);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
	}

	/**
	 * Delete a custom attribute together with its values
	 *
	 * @param int $id ID of the attribute
	 * @return DataResponse<Http::STATUS_NO_CONTENT, array{}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 *
	 * 204: Attribute deleted
	 * 403: Not an Interspace administrator
	 * 404: Attribute not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/attributes/{id}', requirements: ['id' => '\d+'])]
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
