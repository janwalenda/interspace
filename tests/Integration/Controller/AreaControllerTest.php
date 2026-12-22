<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Controller;

use OCA\Interspace\Controller\AreaController;
use OCA\Interspace\Domain\Area\AreaTree;
use OCA\Interspace\Domain\Area\InvalidAreaTreeException;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Service\AreaService;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AreaController::class)]
#[CoversClass(AreaService::class)]
final class AreaControllerTest extends DatabaseTestCase {
	private static TestUsers $testUsers;
	private static IUser $admin;
	private static IUser $stateAdmin;
	private static IUser $plain;

	private AreaController $controller;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('state-office');
		self::$admin = self::$testUsers->user('admin', ['admin']);
		self::$stateAdmin = self::$testUsers->user('state', ['state-office']);
		self::$plain = self::$testUsers->user('plain');
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->controller = Server::get(AreaController::class);
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testAppAdministratorsSetUpTopLevelAreas(): void {
		TestUsers::signIn(self::$admin);
		$created = $this->body($this->controller->create('State', 'Head office', null, 2), Http::STATUS_CREATED);
		self::assertSame(['parentId' => null, 'name' => 'State', 'description' => 'Head office', 'sortOrder' => 2, 'canEdit' => true, 'canDelete' => true], array_diff_key($created, ['id' => true]));
		self::assertContains($this->id($created), array_column($this->body($this->controller->index(), Http::STATUS_OK), 'id'));

		TestUsers::signIn(self::$plain);
		$this->body($this->controller->create('Mine'), Http::STATUS_FORBIDDEN);
		self::assertSame([], $this->body($this->controller->index(), Http::STATUS_OK));

		TestUsers::signIn(null);
		$this->body($this->controller->index(), Http::STATUS_FORBIDDEN);
	}

	public function testAreaAdministratorsManageTheirSubtree(): void {
		$state = $this->fixtures->area('State');
		$other = $this->fixtures->area('Other state');
		Server::get(PermissionService::class)->setAdmins(AdminScope::Area, $state->getId(), [self::$testUsers->groupId('state-office')]);
		TestUsers::signIn(self::$stateAdmin);

		$districts = $this->id($this->body($this->controller->create('Districts', null, $state->getId()), Http::STATUS_CREATED));
		$district = $this->body($this->controller->create('District', null, $districts), Http::STATUS_CREATED);
		self::assertTrue($district['canEdit'] ?? null);
		self::assertTrue($district['canDelete'] ?? null);
		$offices = $this->id($this->body($this->controller->create('Offices', null, $state->getId()), Http::STATUS_CREATED));

		$listed = $this->body($this->controller->index(), Http::STATUS_OK);
		// Ordered by sort order, then name.
		self::assertSame([$this->id($district), $districts, $offices, $state->getId()], array_column($listed, 'id'));
		// The state office may edit its own area, but only an app administrator may move or delete it.
		self::assertSame([true, false], [$listed[3]['canEdit'] ?? null, $listed[3]['canDelete'] ?? null]);

		// Move a district between areas they administer on both sides.
		$moved = $this->body($this->controller->update($this->id($district), 'District', null, $offices), Http::STATUS_OK);
		self::assertSame($offices, $moved['parentId'] ?? null);
		$this->body($this->controller->update($state->getId(), 'State office', null, null), Http::STATUS_OK);

		$this->body($this->controller->create('Elsewhere', null, $other->getId()), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->create('Top', null, null), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->update($this->id($district), 'District', null, $other->getId()), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->update($state->getId(), 'State', null, $other->getId()), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->update($other->getId(), 'Mine', null, null), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->destroy($state->getId()), Http::STATUS_FORBIDDEN);
		$this->body($this->controller->destroy($other->getId()), Http::STATUS_FORBIDDEN);
	}

	public function testTheTreeStaysATree(): void {
		TestUsers::signIn(self::$admin);
		$parent = null;
		$ids = [];
		for ($level = 1; $level <= AreaTree::MAX_DEPTH; $level++) {
			$parent = $ids[] = $this->id($this->body($this->controller->create("Level {$level}", null, $parent), Http::STATUS_CREATED));
		}

		self::assertSame(InvalidAreaTreeException::TOO_DEEP, $this->errorCode($this->controller->create('Too deep', null, $parent)));
		self::assertSame(InvalidAreaTreeException::CYCLE, $this->errorCode($this->controller->update($ids[0], 'Level 1', null, $ids[2])));
		self::assertSame(InvalidAreaTreeException::UNKNOWN_PARENT, $this->errorCode($this->controller->create('Lost', null, PHP_INT_MAX)));
		self::assertSame('name', $this->body($this->controller->create(''), Http::STATUS_BAD_REQUEST)['errors'][0]['field'] ?? null);
		$this->body($this->controller->update(PHP_INT_MAX, 'X'), Http::STATUS_NOT_FOUND);
	}

	public function testOnlyEmptyAreasCanBeDeleted(): void {
		$state = $this->fixtures->area('State');
		$district = $this->fixtures->area('District', $state);
		$withSchedule = $this->fixtures->area('With schedule');
		$this->fixtures->schedule('Office', $withSchedule);
		$permissions = Server::get(PermissionService::class);
		$permissions->setAdmins(AdminScope::Area, $district->getId(), [self::$testUsers->groupId('state-office')]);
		TestUsers::signIn(self::$admin);

		$this->body($this->controller->destroy($state->getId()), Http::STATUS_CONFLICT);
		$this->body($this->controller->destroy($withSchedule->getId()), Http::STATUS_CONFLICT);
		$this->body($this->controller->destroy($district->getId()), Http::STATUS_NO_CONTENT);
		self::assertSame([], $permissions->adminAssignments(AdminScope::Area, $district->getId()), 'administrators are removed with the area');
		$this->body($this->controller->destroy($state->getId()), Http::STATUS_NO_CONTENT);
		$this->body($this->controller->destroy($state->getId()), Http::STATUS_NOT_FOUND);
	}

	/**
	 * @param DataResponse<Http::STATUS_*, array<array-key, mixed>, array<string, mixed>> $response
	 */
	private function errorCode(DataResponse $response): mixed {
		$body = $this->body($response, Http::STATUS_BAD_REQUEST);
		$errors = $body['errors'] ?? null;
		self::assertIsArray($errors);
		$first = $errors[0] ?? null;
		self::assertIsArray($first);
		return $first['code'] ?? null;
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
