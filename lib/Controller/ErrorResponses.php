<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller;

use DateTimeInterface;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\RuleViolationException;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\ResponseDefinitions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;

/**
 * Maps domain exceptions to OCS error responses with a consistent body.
 *
 * @psalm-import-type InterspaceError from ResponseDefinitions
 */
trait ErrorResponses {
	/**
	 * @return DataResponse<Http::STATUS_NOT_FOUND, InterspaceError, array{}>
	 */
	private function notFound(NotFoundException $e): DataResponse {
		return new DataResponse(['message' => $e->getMessage()], Http::STATUS_NOT_FOUND);
	}

	/**
	 * @return DataResponse<Http::STATUS_BAD_REQUEST, InterspaceError, array{}>
	 */
	private function invalid(ValidationException $e): DataResponse {
		return new DataResponse([
			'message' => 'Validation failed',
			'errors' => array_map(static fn (ValidationError $error): array => $error->toArray(), $e->errors),
		], Http::STATUS_BAD_REQUEST);
	}

	/**
	 * @return DataResponse<Http::STATUS_FORBIDDEN, InterspaceError, array{}>
	 */
	private function forbidden(ForbiddenException $e): DataResponse {
		return new DataResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
	}

	/**
	 * @return DataResponse<Http::STATUS_CONFLICT, InterspaceError, array{}>
	 */
	private function ruleViolations(RuleViolationException $e): DataResponse {
		return new DataResponse([
			'message' => 'The reservation breaks booking rules',
			'violations' => array_map(static fn (RuleViolation $v): array => [
				'code' => $v->code,
				'message' => $v->message,
				'resourceId' => $v->resourceId,
				'start' => $v->occurrenceStart?->format(DateTimeInterface::ATOM),
				'parameters' => $v->parameters,
			], $e->violations),
		], Http::STATUS_CONFLICT);
	}

	/**
	 * @return DataResponse<Http::STATUS_CONFLICT, InterspaceError, array{}>
	 */
	private function conflict(ConflictException $e): DataResponse {
		return new DataResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
	}
}
