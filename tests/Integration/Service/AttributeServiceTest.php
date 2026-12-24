<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\Controller\AttributeController;
use OCA\Interspace\Controller\ReservationController;
use OCA\Interspace\Controller\ResourceCatalogController;
use OCA\Interspace\Controller\ResourceController;
use OCA\Interspace\Db\AttributeMapper;
use OCA\Interspace\Db\AttributeValueMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Domain\Attribute\AttributeValidator;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCA\Interspace\Domain\Enum\ChangeScope;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\AttributeService;
use OCA\Interspace\Service\Input\AttributeInput;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ResourceInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ResourceCatalogService;
use OCA\Interspace\Service\ResourceService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AttributeService::class)]
#[CoversClass(AttributeController::class)]
#[CoversClass(AttributeMapper::class)]
#[CoversClass(AttributeValueMapper::class)]
#[CoversClass(ReservationService::class)]
#[CoversClass(ResourceService::class)]
#[CoversClass(ResourceCatalogService::class)]
final class AttributeServiceTest extends DatabaseTestCase {
	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $facility;

	private AttributeService $attributes;
	private ReservationService $reservations;
	private BookableResource $room;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('facility');
		self::$alice = self::$testUsers->user('alice');
		self::$facility = self::$testUsers->user('facility', ['facility']);
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->attributes = Server::get(AttributeService::class);
		$this->reservations = Server::get(ReservationService::class);
		$schedule = Server::get(ScheduleService::class)->create(ScheduleInput::fromArray([
			'name' => 'Office', 'timezone' => 'Europe/Berlin',
			'slots' => array_map(static fn (int $start): array => ['startMinute' => $start, 'endMinute' => $start + 60], range(480, 1020, 60)),
		]));
		$this->room = $this->fixtures->resource($schedule, 'Board room');
		Server::get(PermissionService::class)->setAdmins(AdminScope::App, null, [self::$testUsers->groupId('facility')]);
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testDefinitionsCanBeChangedButNotMovedToAnotherEntity(): void {
		$created = $this->attribute('reservation', 'select', 'Catering', ['options' => ['Coffee', 'Lunch'], 'sortOrder' => 2]);
		$this->attribute('reservation', 'text', 'Cost center', ['sortOrder' => 1]);
		$this->attribute('resource', 'checkbox', 'Wheelchair accessible');

		self::assertSame(['Cost center', 'Catering', 'Wheelchair accessible'], array_map(static fn ($a): string => $a->getLabel(), $this->attributes->list()));
		$updated = $this->attributes->update($created, AttributeInput::fromArray(['entity' => 'reservation', 'type' => 'select', 'label' => 'Food', 'options' => ['Coffee']]));
		self::assertSame(['Coffee'], $updated->getOptionList());

		$this->assertErrors([['entity', AttributeService::CODE_IMMUTABLE]], fn () => $this->attributes->update($created, AttributeInput::fromArray(['entity' => 'resource', 'type' => 'text', 'label' => 'X'])));
		$this->assertThrows(NotFoundException::class, fn () => $this->attributes->update(PHP_INT_MAX, AttributeInput::fromArray(['entity' => 'resource', 'type' => 'text', 'label' => 'X'])));
		$this->assertThrows(NotFoundException::class, fn () => $this->attributes->delete(PHP_INT_MAX));
	}

	public function testReservationsValidateStoreAndHideAttributes(): void {
		$costCenter = $this->attribute('reservation', 'text', 'Cost center', ['required' => true, 'pattern' => '^[A-Z]{2}-\d{3}$']);
		$recorded = $this->attribute('reservation', 'checkbox', 'Recorded');
		$internal = $this->attribute('reservation', 'text', 'Internal note', ['adminOnly' => true]);

		$this->assertErrors([["attributes.{$costCenter}", AttributeValidator::CODE_REQUIRED]], fn () => $this->book(self::$alice, []));
		$this->assertErrors([["attributes.{$costCenter}", AttributeValidator::CODE_PATTERN]], fn () => $this->book(self::$alice, [$costCenter => 'ab']));

		// Alice cannot set the internal note; it is quietly ignored.
		$booked = $this->book(self::$alice, [$costCenter => 'AB-123', $recorded => true, $internal => 'Mine']);
		self::assertSame([$costCenter => 'AB-123', $recorded => '1'], $booked->attributes);
		self::assertSame([$costCenter => 'AB-123', $recorded => '1'], $this->reservations->snapshot($booked->series->getId())->attributes);

		// The administrator sets it, and Alice's later changes keep it but never show it to her.
		$first = $this->firstId($booked);
		$this->reservations->update(self::$facility, $first, ChangeScope::All, $this->input([$costCenter => 'AB-123', $internal => 'Invoice sent']));
		$changed = $this->reservations->update(self::$alice, $first, ChangeScope::All, $this->input([$costCenter => 'CD-456', $internal => 'Overwritten']));
		self::assertSame([$costCenter => 'CD-456', $internal => 'Invoice sent'], $changed->attributes);
		self::assertSame([['attributeId' => $costCenter, 'value' => 'CD-456']], $this->reservations->attributesFor(self::$alice, $changed));
		self::assertSame(self::values([$costCenter => 'CD-456', $internal => 'Invoice sent']), $this->reservations->attributesFor(self::$facility, $changed));

		// Without attributes (as for calendar bookings) the stored ones stay and required ones are not enforced.
		$kept = $this->reservations->update(self::$alice, $first, ChangeScope::All, $this->input(null));
		self::assertSame($changed->attributes, $kept->attributes);
		self::assertSame([], $this->reservations->create(self::$alice, $this->input(null, '13:00'))->attributes);

		$this->reservations->delete(self::$alice, $first, ChangeScope::All);
		self::assertSame([], $this->attributes->valuesOf(AttributeEntity::Reservation, [$booked->series->getId()]));
	}

	public function testDetachedOccurrencesCopyTheAttributes(): void {
		$costCenter = $this->attribute('reservation', 'text', 'Cost center');
		$series = $this->reservations->create(self::$alice, $this->input([$costCenter => 'AB-123'], recurrence: ['type' => 'daily', 'count' => 2]));
		$second = ($series->reservations[1] ?? self::fail('No second occurrence'))->getId();

		$detached = $this->reservations->update(self::$alice, $second, ChangeScope::This, ReservationInput::fromArray([
			'resourceIds' => [$this->room->getId()], 'title' => 'Sync',
			'start' => '2027-01-12T11:00:00+01:00', 'end' => '2027-01-12T12:00:00+01:00',
		]));

		self::assertSame([$costCenter => 'AB-123'], $detached->attributes);
		self::assertNotSame($series->series->getId(), $detached->series->getId());
	}

	public function testResourcesAndTypesCarryAttributes(): void {
		$seats = $this->attribute('resource', 'text', 'Seats', ['pattern' => '^\d+$']);
		$keyCode = $this->attribute('resource', 'text', 'Key code', ['adminOnly' => true]);
		$floor = $this->attribute('resource_type', 'select', 'Floor', ['options' => ['Ground', 'First']]);
		$resources = Server::get(ResourceService::class);
		$catalog = Server::get(ResourceCatalogService::class);

		$lab = $resources->create($this->resourceInput('Lab'), self::values([$seats => '12', $keyCode => '4711']));
		self::assertSame([$seats => '12', $keyCode => '4711'], $this->attributes->valuesOf(AttributeEntity::Resource, [$lab->getId()])[$lab->getId()] ?? null);
		$resources->update($lab->getId(), $this->resourceInput('Lab 2'));
		self::assertSame([$seats => '12', $keyCode => '4711'], $this->attributes->valuesOf(AttributeEntity::Resource, [$lab->getId()])[$lab->getId()] ?? null);
		$this->assertErrors([["attributes.{$seats}", AttributeValidator::CODE_PATTERN]], fn () => $resources->update($lab->getId(), $this->resourceInput('Lab'), self::values([$seats => 'many'])));
		// Entries without an attribute ID or value, and attributes listed twice, are rejected.
		$this->assertErrors(
			[['attributes.0.attributeId', 'required'], ['attributes.2.attributeId', AttributeService::CODE_DUPLICATE], ['attributes.3.value', 'required']],
			fn () => $resources->update($lab->getId(), $this->resourceInput('Lab'), [['value' => '1'], ['attributeId' => $seats, 'value' => '1'], ['attributeId' => $seats, 'value' => '2'], ['attributeId' => $keyCode]]),
		);
		$resources->delete($lab->getId());
		self::assertSame([], $this->attributes->valuesOf(AttributeEntity::Resource, [$lab->getId()]));

		$type = $catalog->createType('Room', null, self::values([$floor => 'First']));
		self::assertSame([$floor => 'First'], $this->attributes->valuesOf(AttributeEntity::ResourceType, [$type->getId()])[$type->getId()] ?? null);
		$catalog->updateType($type->getId(), 'Room', null, self::values([$floor => null]));
		self::assertSame([], $this->attributes->valuesOf(AttributeEntity::ResourceType, [$type->getId()]));
		$this->assertErrors([["attributes.{$floor}", AttributeValidator::CODE_OPTION]], fn () => $catalog->createType('Hall', null, self::values([$floor => 'Roof'])));
		$catalog->updateType($type->getId(), 'Room', null, self::values([$floor => 'Ground']));
		$catalog->deleteType($type->getId());
		self::assertSame([], $this->attributes->valuesOf(AttributeEntity::ResourceType, [$type->getId()]));
	}

	public function testDeletingAnAttributeDeletesItsValues(): void {
		$note = $this->attribute('reservation', 'multiline', 'Note');
		$booked = $this->book(self::$alice, [$note => "Line 1\nLine 2"]);

		$this->attributes->delete($note);

		self::assertSame([], $this->reservations->snapshot($booked->series->getId())->attributes);
	}

	public function testControllers(): void {
		$controller = Server::get(AttributeController::class);
		$body = ['entity' => 'resource', 'type' => 'checkbox', 'label' => 'Projector installed'];

		TestUsers::signIn(self::$alice);
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->create(...$body)->getStatus());
		TestUsers::signIn(self::$facility);
		$created = $this->data($controller->create(...$body), Http::STATUS_CREATED);
		$id = $created['id'] ?? null;
		self::assertIsInt($id);
		self::assertSame('checkbox', $created['type'] ?? null);
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->create('resource', 'select', 'Empty')->getStatus());
		self::assertSame('Beamer installed', $this->data($controller->update($id, 'resource', 'checkbox', 'Beamer installed'), Http::STATUS_OK)['label'] ?? null);
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->update($id, 'reservation', 'checkbox', 'Moved')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->update(PHP_INT_MAX, 'resource', 'checkbox', 'X')->getStatus());

		$resource = $this->data(Server::get(ResourceController::class)->update($this->room->getId(), $this->room->getScheduleId(), 'Board room', attributes: [['attributeId' => $id, 'value' => true]]), Http::STATUS_OK);
		self::assertSame([['attributeId' => $id, 'value' => true]], $resource['attributes'] ?? null);
		$type = $this->data(Server::get(ResourceCatalogController::class)->createType('Room'), Http::STATUS_CREATED);
		self::assertSame([], $type['attributes'] ?? null);

		TestUsers::signIn(self::$alice);
		self::assertSame(['Beamer installed'], array_column($this->data($controller->index(), Http::STATUS_OK), 'label'));
		$listed = $this->data(Server::get(ResourceController::class)->index(), Http::STATUS_OK);
		// Other resources of the instance may be listed as well; look for the test room.
		$room = array_values(array_filter($listed, fn (mixed $entry): bool => is_array($entry) && ($entry['id'] ?? null) === $this->room->getId()))[0] ?? null;
		self::assertIsArray($room);
		self::assertSame([['attributeId' => $id, 'value' => true]], $room['attributes'] ?? null);
		self::assertSame([[]], array_column($this->data(Server::get(ResourceCatalogController::class)->types(), Http::STATUS_OK), 'attributes'));
		$booked = $this->data(Server::get(ReservationController::class)->create([$this->room->getId()], 'Sync', '2027-01-11T10:00:00+01:00', '2027-01-11T11:00:00+01:00', attributes: [['attributeId' => PHP_INT_MAX, 'value' => 'x']]), Http::STATUS_BAD_REQUEST);
		self::assertSame('attributes.' . PHP_INT_MAX, $booked['errors'][0]['field'] ?? null);
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->destroy($id)->getStatus());

		TestUsers::signIn(self::$facility);
		self::assertSame(Http::STATUS_NO_CONTENT, $controller->destroy($id)->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->destroy($id)->getStatus());

		TestUsers::signIn(null);
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->index()->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, Server::get(ResourceCatalogController::class)->types()->getStatus());
	}

	/**
	 * @param array<string, mixed> $extra
	 */
	private function attribute(string $entity, string $type, string $label, array $extra = []): int {
		return $this->attributes->create(AttributeInput::fromArray(['entity' => $entity, 'type' => $type, 'label' => $label] + $extra))->getId();
	}

	/**
	 * @param array<int, mixed> $attributes
	 */
	private function book(IUser $user, array $attributes): SeriesSnapshot {
		return $this->reservations->create($user, $this->input($attributes));
	}

	/**
	 * @param array<int, mixed>|null $attributes
	 * @param array<string, mixed>|null $recurrence
	 */
	private function input(?array $attributes, string $start = '10:00', ?array $recurrence = null): ReservationInput {
		[$hour] = explode(':', $start);
		return ReservationInput::fromArray([
			'resourceIds' => [$this->room->getId()],
			'title' => 'Sync',
			'start' => "2027-01-11T{$start}:00+01:00",
			'end' => sprintf('2027-01-11T%02d:00:00+01:00', (int)$hour + 1),
			'recurrence' => $recurrence,
			'attributes' => $attributes === null ? null : self::values($attributes),
		]);
	}

	/**
	 * Values in their API form.
	 *
	 * @param array<int, mixed> $values values keyed by attribute ID
	 * @return list<array{attributeId: int, value: mixed}>
	 */
	private static function values(array $values): array {
		return array_map(static fn (int $id, mixed $value): array => ['attributeId' => $id, 'value' => $value], array_keys($values), array_values($values));
	}

	private function resourceInput(string $name): ResourceInput {
		return ResourceInput::fromArray(['scheduleId' => $this->room->getScheduleId(), 'name' => $name]);
	}

	private function firstId(SeriesSnapshot $snapshot): int {
		return ($snapshot->reservations[0] ?? self::fail('No occurrence'))->getId();
	}

	/**
	 * @param list<array{string, string}> $expected field and code
	 * @param callable(): mixed $call
	 */
	private function assertErrors(array $expected, callable $call): void {
		try {
			$call();
			self::fail('Invalid input was accepted');
		} catch (ValidationException $e) {
			self::assertSame($expected, array_map(static fn (ValidationError $error): array => [$error->field, $error->code], $e->errors));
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
