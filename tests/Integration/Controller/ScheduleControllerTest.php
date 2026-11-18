<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Controller;

use OCA\Interspace\Controller\ErrorResponses;
use OCA\Interspace\Controller\ScheduleController;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;

#[CoversClass(ScheduleController::class)]
#[CoversTrait(ErrorResponses::class)]
final class ScheduleControllerTest extends DatabaseTestCase {
	private const SLOTS = [['startMinute' => 480, 'endMinute' => 720]];

	private ScheduleController $controller;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->controller = Server::get(ScheduleController::class);
	}

	public function testCreateShowListAndSlots(): void {
		$created = $this->body($this->controller->create('Main', 'Europe/Berlin', self::SLOTS, 'HQ', 1, 5), Http::STATUS_CREATED);
		self::assertSame('Main', $created['name'] ?? null);
		self::assertSame(5, $created['daysVisible'] ?? null);
		$id = $this->id($created);

		$shown = $this->body($this->controller->show($id), Http::STATUS_OK);
		self::assertSame([['weekday' => null, 'startMinute' => 480, 'endMinute' => 720, 'bookable' => true, 'label' => null]], $shown['slots'] ?? null);

		self::assertContains($id, array_column($this->controller->index()->getData(), 'id'));

		self::assertSame(
			[['start' => '2026-11-20T08:00:00+01:00', 'end' => '2026-11-20T12:00:00+01:00', 'bookable' => true, 'label' => null]],
			$this->body($this->controller->slots($id, '2026-11-20', 1), Http::STATUS_OK),
		);
	}

	public function testInvalidInputReturnsAllErrors(): void {
		$body = $this->body($this->controller->create('', 'Nowhere/Land', []), Http::STATUS_BAD_REQUEST);

		$errors = $body['errors'] ?? null;
		self::assertIsArray($errors);
		self::assertSame(['name', 'timezone', 'slots'], array_column($errors, 'field'));
	}

	public function testUpdateAndErrors(): void {
		$id = $this->id($this->body($this->controller->create('Main', 'UTC', self::SLOTS), Http::STATUS_CREATED));

		$updated = $this->body($this->controller->update($id, 'Renamed', 'UTC', self::SLOTS), Http::STATUS_OK);
		self::assertSame('Renamed', $updated['name'] ?? null);

		$this->body($this->controller->update($id, 'Renamed', 'UTC', []), Http::STATUS_BAD_REQUEST);
		$this->body($this->controller->update(PHP_INT_MAX, 'X', 'UTC', self::SLOTS), Http::STATUS_NOT_FOUND);
		$this->body($this->controller->show(PHP_INT_MAX), Http::STATUS_NOT_FOUND);
		$this->body($this->controller->slots(PHP_INT_MAX, '2026-11-20'), Http::STATUS_NOT_FOUND);
		$this->body($this->controller->slots($id, 'tomorrow'), Http::STATUS_BAD_REQUEST);
	}

	public function testDestroy(): void {
		$free = $this->id($this->body($this->controller->create('Free', 'UTC', self::SLOTS), Http::STATUS_CREATED));
		$busy = $this->id($this->body($this->controller->create('Busy', 'UTC', self::SLOTS), Http::STATUS_CREATED));
		$this->fixtures->resource(Server::get(ScheduleService::class)->find($busy));

		$this->body($this->controller->destroy($free), Http::STATUS_NO_CONTENT);
		$this->body($this->controller->destroy($free), Http::STATUS_NOT_FOUND);
		$conflict = $this->body($this->controller->destroy($busy), Http::STATUS_CONFLICT);
		$message = $conflict['message'] ?? null;
		self::assertIsString($message);
		self::assertStringContainsString('resources', $message);
	}

	/**
	 * @param DataResponse<Http::STATUS_*, array<array-key, mixed>, array<string, mixed>> $response
	 * @return array<array-key, mixed>
	 */
	private function body(DataResponse $response, int $expectedStatus): array {
		self::assertSame($expectedStatus, $response->getStatus());
		return $response->getData();
	}

	/**
	 * @param array<array-key, mixed> $body
	 */
	private function id(array $body): int {
		$id = $body['id'] ?? null;
		self::assertIsInt($id);
		return $id;
	}
}
