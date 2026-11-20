<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Controller;

use OCA\Interspace\Controller\ErrorResponses;
use OCA\Interspace\Controller\ReservationController;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;

#[CoversClass(ReservationController::class)]
#[CoversTrait(ErrorResponses::class)]
final class ReservationControllerTest extends DatabaseTestCase {
	private const START = '2027-01-11T10:00:00+01:00';
	private const END = '2027-01-11T11:00:00+01:00';

	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $outsider;

	private ReservationController $controller;
	private BookableResource $room;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$alice = self::$testUsers->user('alice');
		self::$outsider = self::$testUsers->user('outsider');
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$schedule = Server::get(ScheduleService::class)->create(ScheduleInput::fromArray([
			'name' => 'Office', 'timezone' => 'Europe/Berlin',
			'slots' => array_map(static fn (int $start): array => ['startMinute' => $start, 'endMinute' => $start + 60], range(480, 1020, 60)),
		]));
		$this->room = $this->fixtures->resource($schedule, 'Room');
		$this->controller = Server::get(ReservationController::class);
		TestUsers::signIn(self::$alice);
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testBookShowChangeAndCancel(): void {
		$created = $this->body($this->controller->create([$this->room->getId()], 'Sync', self::START, self::END, recurrence: ['type' => 'daily', 'count' => 2]), Http::STATUS_CREATED);
		self::assertSame('approved', $created['status'] ?? null);
		self::assertSame('2027-01-11T09:00:00+00:00', $created['start'] ?? null);
		self::assertSame(2, $created['occurrences'] ?? null);
		self::assertTrue($created['canEdit'] ?? null);
		self::assertSame([self::$alice->getUID() => self::$alice->getDisplayName()], $created['displayNames'] ?? null);
		$id = $this->id($created);

		self::assertSame('Sync', $this->body($this->controller->show($id), Http::STATUS_OK)['title'] ?? null);
		$occupancy = $this->body($this->controller->index([(string)$this->room->getId()], '2027-01-11T00:00:00+01:00', '2027-01-13T00:00:00+01:00'), Http::STATUS_OK);
		self::assertCount(2, $occupancy);

		$changed = $this->body($this->controller->update($id, 'all', [$this->room->getId()], 'Renamed', self::START, self::END), Http::STATUS_OK);
		self::assertSame('Renamed', $changed['title'] ?? null);
		self::assertSame(1, $changed['occurrences'] ?? null);

		$this->body($this->controller->destroy($id, 'all'), Http::STATUS_NO_CONTENT);
		$this->body($this->controller->show($id), Http::STATUS_NOT_FOUND);
	}

	public function testErrorsAreMappedToStatusCodes(): void {
		$this->body($this->controller->create([], '', 'tomorrow', self::END), Http::STATUS_BAD_REQUEST);
		$id = $this->id($this->body($this->controller->create([$this->room->getId()], 'Sync', self::START, self::END), Http::STATUS_CREATED));

		$conflict = $this->body($this->controller->create([$this->room->getId()], 'Clash', self::START, self::END), Http::STATUS_CONFLICT);
		$violations = $conflict['violations'] ?? null;
		self::assertIsArray($violations);
		self::assertSame(['conflict'], array_column($violations, 'code'));
		self::assertSame([$this->room->getId()], array_column($violations, 'resourceId'));

		$this->body($this->controller->update($id, 'sometimes', [$this->room->getId()], 'X', self::START, self::END), Http::STATUS_BAD_REQUEST);
		$this->body($this->controller->destroy($id, 'sometimes'), Http::STATUS_BAD_REQUEST);
		$this->body($this->controller->update(PHP_INT_MAX, 'all', [$this->room->getId()], 'X', self::START, self::END), Http::STATUS_NOT_FOUND);
		$this->body($this->controller->index(['abc'], self::START, self::END), Http::STATUS_BAD_REQUEST);

		TestUsers::signIn(self::$outsider);
		$this->body($this->controller->show($id), Http::STATUS_NOT_FOUND);
		$this->body($this->controller->update($id, 'all', [$this->room->getId()], 'Mine', self::START, self::END), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->destroy($id, 'all'), Http::STATUS_FORBIDDEN);
		$hidden = $this->body($this->controller->index([(string)$this->room->getId()], self::START, self::END), Http::STATUS_OK);
		self::assertIsArray($hidden[0] ?? null);
		self::assertNull($hidden[0]['title'] ?? null);

		TestUsers::signIn(null);
		$this->body($this->controller->show($id), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->create([$this->room->getId()], 'Anon', self::START, self::END), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->update($id, 'all', [$this->room->getId()], 'Anon', self::START, self::END), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->destroy($id), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->index([], self::START, self::END), Http::STATUS_FORBIDDEN);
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
