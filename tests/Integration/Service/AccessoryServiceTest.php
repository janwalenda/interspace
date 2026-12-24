<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\Controller\AccessoryController;
use OCA\Interspace\Db\AccessoryMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\ResourceAccessory;
use OCA\Interspace\Db\ResourceAccessoryMapper;
use OCA\Interspace\Db\SeriesAccessory;
use OCA\Interspace\Db\SeriesAccessoryMapper;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\ChangeScope;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Domain\Validation\Rule\AccessoryAvailabilityRule;
use OCA\Interspace\Domain\Validation\Rule\AccessoryResourceRule;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\RuleViolationException;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\AccessoryDetails;
use OCA\Interspace\Service\AccessoryService;
use OCA\Interspace\Service\Input\AccessoryInput;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ReservationChecker;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ResourceService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCA\Interspace\Service\SettingsService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AccessoryService::class)]
#[CoversClass(AccessoryController::class)]
#[CoversClass(AccessoryMapper::class)]
#[CoversClass(ResourceAccessoryMapper::class)]
#[CoversClass(SeriesAccessoryMapper::class)]
#[CoversClass(ReservationChecker::class)]
#[CoversClass(ReservationService::class)]
final class AccessoryServiceTest extends DatabaseTestCase {
	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $bob;
	private static IUser $manager;

	private AccessoryService $accessories;
	private ReservationService $reservations;
	private BookableResource $room;
	private BookableResource $lab;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('managers');
		self::$alice = self::$testUsers->user('alice');
		self::$bob = self::$testUsers->user('bob');
		self::$manager = self::$testUsers->user('manager', ['managers']);
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->accessories = Server::get(AccessoryService::class);
		$this->reservations = Server::get(ReservationService::class);
		$schedule = Server::get(ScheduleService::class)->create(ScheduleInput::fromArray([
			'name' => 'Office', 'timezone' => 'Europe/Berlin',
			'slots' => array_map(static fn (int $start): array => ['startMinute' => $start, 'endMinute' => $start + 30], range(480, 1050, 30)),
		]));
		$this->room = $this->fixtures->resource($schedule, 'Board room');
		$this->lab = $this->fixtures->resource($schedule, 'Lab');
		Server::get(PermissionService::class)->setAdmins(AdminScope::App, null, [self::$testUsers->groupId('managers')]);
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testCreateUpdateAndDelete(): void {
		$created = $this->accessories->create(AccessoryInput::fromArray([
			'name' => 'Projector', 'quantity' => 2,
			'resources' => [['resourceId' => $this->lab->getId(), 'maxQuantity' => 1], ['resourceId' => $this->room->getId()]],
		]));
		self::assertSame('Projector', $created->accessory->getName());
		self::assertSame(2, $created->accessory->getQuantity());
		self::assertSame([$this->room->getId(), $this->lab->getId()], $this->resourceIds($created));
		self::assertSame([null, 1], array_map(static fn (ResourceAccessory $b): ?int => $b->getMaxQuantity(), $created->resources));

		$updated = $this->accessories->update($created->accessory->getId(), AccessoryInput::fromArray(['name' => 'Beamer', 'description' => 'HDMI']));
		self::assertNull($updated->accessory->getQuantity());
		self::assertSame('HDMI', $updated->accessory->getDescription());
		self::assertSame([], $updated->resources);
		$this->accessories->create(AccessoryInput::fromArray(['name' => 'Adapter', 'resources' => [['resourceId' => $this->room->getId()]]]));
		self::assertSame(['Adapter', 'Beamer'], array_map(static fn (AccessoryDetails $a): string => $a->accessory->getName(), $this->accessories->list()));
		self::assertSame([[$this->room->getId()], []], array_map($this->resourceIds(...), $this->accessories->list()));

		$this->accessories->delete($created->accessory->getId());
		self::assertSame(['Adapter'], array_map(static fn (AccessoryDetails $a): string => $a->accessory->getName(), $this->accessories->list()));
		$this->assertThrows(NotFoundException::class, fn () => $this->accessories->delete($created->accessory->getId()));
		$this->assertThrows(NotFoundException::class, fn () => $this->accessories->update($created->accessory->getId(), AccessoryInput::fromArray(['name' => 'Gone'])));
	}

	public function testUnknownResourcesAreRefused(): void {
		try {
			$this->accessories->create(AccessoryInput::fromArray(['name' => 'Projector', 'resources' => [['resourceId' => $this->room->getId()], ['resourceId' => PHP_INT_MAX]]]));
			self::fail('An unknown resource was accepted');
		} catch (ValidationException $e) {
			self::assertSame([['resources.1.resourceId', AccessoryService::CODE_UNKNOWN_RESOURCE]], array_map(static fn (ValidationError $error): array => [$error->field, $error->code], $e->errors));
		}
		self::assertSame([], $this->accessories->list());
	}

	public function testReservationsBookAccessoriesWithinTheStock(): void {
		$projector = $this->accessory('Projector', 2);
		$booked = $this->book(self::$alice, '10:00', '11:00', [[$projector, 2]]);
		self::assertSame([[$projector, 2]], $this->accessoriesOf($booked));
		self::assertSame([[$projector, 2]], $this->accessoriesOf($this->reservations->snapshot($booked->series->getId())));

		$this->assertViolations([AccessoryAvailabilityRule::CODE], fn () => $this->book(self::$bob, '10:30', '11:30', [[$projector, 1]], $this->lab));
		// Back to back is fine, and so is the other resource as soon as the projectors are back.
		$this->book(self::$bob, '11:00', '12:00', [[$projector, 2]], $this->lab);

		// A change of the booking does not conflict with itself.
		$changed = $this->reservations->update(self::$alice, $this->firstId($booked), ChangeScope::All, $this->input('10:00', '10:30', [[$projector, 1]]));
		self::assertSame([[$projector, 1]], $this->accessoriesOf($changed));
		$this->book(self::$bob, '10:00', '11:00', [[$projector, 1]], $this->lab);
		$this->assertViolations([AccessoryAvailabilityRule::CODE], fn () => $this->book(self::$bob, '10:30', '11:00', [[$projector, 2]]));
	}

	public function testRejectedAndPendingReservationsFollowTheBlockingSetting(): void {
		$projector = $this->accessory('Projector', 1);
		$pending = $this->reservations->snapshot($this->fixtures->series([$this->room], [[1_799_658_000, 1_799_661_600]], ReservationStatus::Pending)->getId());
		$this->link($pending, $projector, 1);
		$rejected = $this->reservations->snapshot($this->fixtures->series([$this->room], [[1_799_658_000, 1_799_661_600]], ReservationStatus::Rejected)->getId());
		$this->link($rejected, $projector, 1);

		$this->assertViolations([AccessoryAvailabilityRule::CODE], fn () => $this->book(self::$bob, '10:00', '11:00', [[$projector, 1]], $this->lab));
		Server::get(SettingsService::class)->setPendingBlocksSlots(false);
		try {
			$this->book(self::$bob, '10:00', '11:00', [[$projector, 1]], $this->lab);
		} finally {
			Server::get(SettingsService::class)->setPendingBlocksSlots(true);
		}
	}

	public function testBoundAccessoriesFollowTheirResources(): void {
		$cable = $this->accessories->create(AccessoryInput::fromArray(['name' => 'Cable', 'resources' => [['resourceId' => $this->lab->getId(), 'minQuantity' => 1, 'maxQuantity' => 2]]]))->accessory->getId();

		$this->assertViolations([AccessoryResourceRule::CODE_NOT_OFFERED], fn () => $this->book(self::$alice, '10:00', '11:00', [[$cable, 1]]));
		$this->assertViolations([AccessoryResourceRule::CODE_TOO_FEW], fn () => $this->book(self::$alice, '10:00', '11:00', [], $this->lab));
		$this->assertViolations([AccessoryResourceRule::CODE_TOO_MANY], fn () => $this->book(self::$alice, '10:00', '11:00', [[$cable, 3]], $this->lab));
		$this->book(self::$alice, '10:00', '11:00', [[$cable, 2]], $this->lab);
	}

	public function testUnknownAccessoriesAreRefused(): void {
		try {
			$this->book(self::$alice, '10:00', '11:00', [[PHP_INT_MAX, 1]]);
			self::fail('An unknown accessory was accepted');
		} catch (ValidationException $e) {
			self::assertSame([['accessories.0.id', ReservationService::CODE_UNKNOWN_ACCESSORY]], array_map(static fn (ValidationError $error): array => [$error->field, $error->code], $e->errors));
		}
	}

	public function testDetachedOccurrencesKeepTheirOwnAccessoriesAndDeletingCleansUp(): void {
		$projector = $this->accessory('Projector', 3);
		$series = $this->reservations->create(self::$alice, $this->input('10:00', '11:00', [[$projector, 1]], ['recurrence' => ['type' => 'daily', 'count' => 3]]));
		$second = ($series->reservations[1] ?? self::fail('No second occurrence'))->getId();

		$detached = $this->reservations->update(self::$alice, $second, ChangeScope::This, $this->input('10:00', '11:00', [[$projector, 3]], ['start' => '2027-01-12T10:00:00+01:00', 'end' => '2027-01-12T11:00:00+01:00']));
		self::assertSame([[$projector, 3]], $this->accessoriesOf($detached));
		self::assertSame([[$projector, 1]], $this->accessoriesOf($this->reservations->snapshot($series->series->getId())));

		$this->reservations->delete(self::$alice, $this->firstId($series), ChangeScope::All);
		$this->reservations->delete(self::$alice, $this->firstId($detached), ChangeScope::All);
		self::assertSame([], Server::get(SeriesAccessoryMapper::class)->findBySeries($series->series->getId()));
		self::assertSame([], Server::get(SeriesAccessoryMapper::class)->findBySeries($detached->series->getId()));
	}

	public function testDeletingAnAccessoryOrResourceRemovesItsLinks(): void {
		$projector = $this->accessory('Projector', 1);
		$booked = $this->book(self::$alice, '10:00', '11:00', [[$projector, 1]]);
		$bound = $this->accessories->create(AccessoryInput::fromArray(['name' => 'Cable', 'resources' => [['resourceId' => $this->lab->getId()]]]));

		$this->accessories->delete($projector);
		self::assertSame([], $this->reservations->snapshot($booked->series->getId())->accessories);
		Server::get(ResourceService::class)->delete($this->lab->getId());
		self::assertSame([], Server::get(ResourceAccessoryMapper::class)->findByAccessories([$bound->accessory->getId()]));
	}

	public function testController(): void {
		$controller = Server::get(AccessoryController::class);
		$body = ['name' => 'Projector', 'quantity' => 2, 'resources' => [['resourceId' => $this->room->getId(), 'minQuantity' => null, 'maxQuantity' => 1]]];

		TestUsers::signIn(self::$alice);
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->create(...$body)->getStatus());
		TestUsers::signIn(self::$manager);
		$created = $this->data($controller->create(...$body), Http::STATUS_CREATED);
		$id = $created['id'] ?? null;
		self::assertIsInt($id);
		self::assertSame([['resourceId' => $this->room->getId(), 'minQuantity' => null, 'maxQuantity' => 1]], $created['resources'] ?? null);
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->create('')->getStatus());
		self::assertSame('Beamer', $this->data($controller->update($id, 'Beamer'), Http::STATUS_OK)['name'] ?? null);
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->update($id, 'Beamer', quantity: -1)->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->update(PHP_INT_MAX, 'Beamer')->getStatus());

		TestUsers::signIn(self::$alice);
		self::assertSame(['Beamer'], array_column($this->data($controller->index(), Http::STATUS_OK), 'name'));
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->update($id, 'Mine')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->destroy($id)->getStatus());

		TestUsers::signIn(self::$manager);
		self::assertSame(Http::STATUS_NO_CONTENT, $controller->destroy($id)->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->destroy($id)->getStatus());

		TestUsers::signIn(null);
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->index()->getStatus());
	}

	private function accessory(string $name, ?int $quantity): int {
		return $this->accessories->create(AccessoryInput::fromArray(['name' => $name, 'quantity' => $quantity]))->accessory->getId();
	}

	/**
	 * @param list<array{int, int}> $accessories accessory ID and quantity
	 */
	private function book(IUser $user, string $start, string $end, array $accessories, ?BookableResource $resource = null): SeriesSnapshot {
		return $this->reservations->create($user, $this->input($start, $end, $accessories, ['resourceIds' => [($resource ?? $this->room)->getId()]]));
	}

	/**
	 * @param list<array{int, int}> $accessories accessory ID and quantity
	 * @param array<string, mixed> $overrides
	 */
	private function input(string $start, string $end, array $accessories, array $overrides = []): ReservationInput {
		return ReservationInput::fromArray($overrides + [
			'resourceIds' => [$this->room->getId()],
			'title' => 'Sync',
			'start' => "2027-01-11T{$start}:00+01:00",
			'end' => "2027-01-11T{$end}:00+01:00",
			'accessories' => array_map(static fn (array $a): array => ['id' => $a[0], 'quantity' => $a[1]], $accessories),
		]);
	}

	private function link(SeriesSnapshot $snapshot, int $accessoryId, int $quantity): void {
		$link = new SeriesAccessory();
		$link->setSeriesId($snapshot->series->getId());
		$link->setAccessoryId($accessoryId);
		$link->setQuantity($quantity);
		Server::get(SeriesAccessoryMapper::class)->insert($link);
	}

	/**
	 * @return list<array{int, int}>
	 */
	private function accessoriesOf(SeriesSnapshot $snapshot): array {
		return array_map(static fn (SeriesAccessory $a): array => [$a->getAccessoryId(), $a->getQuantity()], $snapshot->accessories);
	}

	/**
	 * @return list<int>
	 */
	private function resourceIds(AccessoryDetails $details): array {
		return array_map(static fn (ResourceAccessory $b): int => $b->getResourceId(), $details->resources);
	}

	private function firstId(SeriesSnapshot $snapshot): int {
		return ($snapshot->reservations[0] ?? self::fail('No occurrence'))->getId();
	}

	/**
	 * @param list<string> $codes
	 * @param callable(): mixed $booking
	 */
	private function assertViolations(array $codes, callable $booking): void {
		try {
			$booking();
			self::fail('The booking should have been refused');
		} catch (RuleViolationException $e) {
			self::assertSame($codes, array_map(static fn (RuleViolation $v): string => $v->code, $e->violations));
		}
	}

	/**
	 * @return array<array-key, mixed>
	 */
	private function data(DataResponse $response, int $status): array {
		self::assertSame($status, $response->getStatus(), json_encode($response->getData(), JSON_THROW_ON_ERROR));
		$data = $response->getData();
		self::assertIsArray($data);
		return $data;
	}

	/**
	 * @param class-string<\Throwable> $exception
	 * @param callable(): mixed $call
	 */
	private function assertThrows(string $exception, callable $call): void {
		try {
			$call();
		} catch (\Throwable $e) {
			self::assertInstanceOf($exception, $e);
			return;
		}
		self::fail("Expected {$exception}");
	}
}
