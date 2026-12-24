<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Controller;

use OCA\Interspace\Controller\ResourceController;
use OCA\Interspace\Controller\ScheduleController;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A district administrator who is not a Nextcloud administrator sets up rooms in their own area (#57).
 */
#[CoversClass(ScheduleController::class)]
#[CoversClass(ResourceController::class)]
final class DelegatedAdministrationTest extends DatabaseTestCase {
	private const SLOTS = [['weekday' => null, 'startMinute' => 480, 'endMinute' => 720, 'label' => null]];

	private static TestUsers $testUsers;
	private static IUser $districtAdmin;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$districtAdmin = self::$testUsers->user('district');
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testDistrictAdministratorSetsUpRoomsInTheirAreaOnly(): void {
		$state = $this->fixtures->area('State');
		$district = $this->fixtures->area('District', $state);
		$sibling = $this->fixtures->area('Sibling district', $state);
		$siblingSchedule = $this->fixtures->schedule('Sibling office', $sibling);
		$headquarters = $this->fixtures->schedule('Headquarters');
		Server::get(PermissionService::class)->setAdmins(AdminScope::Area, $district->getId(), [], [self::$districtAdmin->getUID()]);
		TestUsers::signIn(self::$districtAdmin);
		$schedules = Server::get(ScheduleController::class);
		$resources = Server::get(ResourceController::class);

		$created = $this->body($schedules->create('District office', 'Europe/Berlin', self::SLOTS, areaId: $district->getId()), Http::STATUS_CREATED);
		self::assertSame($district->getId(), $created['areaId'] ?? null);
		$scheduleId = $this->id($created);
		$room = $this->body($resources->create($scheduleId, 'Meeting room'), Http::STATUS_CREATED);
		$this->body($schedules->update($scheduleId, 'District office', 'Europe/Berlin', self::SLOTS, areaId: $district->getId()), Http::STATUS_OK);
		$this->body($resources->update($this->id($room), $scheduleId, 'Large meeting room'), Http::STATUS_OK);

		$this->body($schedules->create('Elsewhere', 'UTC', self::SLOTS, areaId: $sibling->getId()), Http::STATUS_FORBIDDEN);
		$this->body($schedules->create('Nowhere', 'UTC', self::SLOTS), Http::STATUS_FORBIDDEN);
		$this->body($resources->create($siblingSchedule->getId(), 'Not mine'), Http::STATUS_FORBIDDEN);
		$this->body($resources->create($headquarters->getId(), 'Not mine'), Http::STATUS_FORBIDDEN);
		$this->body($schedules->update($siblingSchedule->getId(), 'Mine', 'UTC', self::SLOTS, areaId: $sibling->getId()), Http::STATUS_FORBIDDEN);
		// Moving a schedule needs the administration of both areas.
		$this->body($schedules->update($scheduleId, 'District office', 'Europe/Berlin', self::SLOTS, areaId: $sibling->getId()), Http::STATUS_FORBIDDEN);
		$this->body($schedules->update($scheduleId, 'District office', 'Europe/Berlin', self::SLOTS), Http::STATUS_FORBIDDEN);
		$this->body($schedules->destroy($siblingSchedule->getId()), Http::STATUS_FORBIDDEN);

		$this->body($resources->destroy($this->id($room)), Http::STATUS_NO_CONTENT);
		$this->body($schedules->destroy($scheduleId), Http::STATUS_NO_CONTENT);
	}

	public function testUnknownAreasAreRejected(): void {
		TestUsers::signIn(self::$testUsers->user('admin', ['admin']));

		$body = $this->body(Server::get(ScheduleController::class)->create('Lost', 'UTC', self::SLOTS, areaId: PHP_INT_MAX), Http::STATUS_BAD_REQUEST);
		self::assertSame('areaId', $body['errors'][0]['field'] ?? null);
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
