<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\Controller\BlackoutController;
use OCA\Interspace\Controller\Serializer\BlackoutSerializer;
use OCA\Interspace\Db\BlackoutMapper;
use OCA\Interspace\Db\BlackoutTimeMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Domain\Validation\Rule\BlackoutRule;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\RuleViolationException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\BlackoutService;
use OCA\Interspace\Service\Input\BlackoutInput;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ReservationChecker;
use OCA\Interspace\Service\ReservationService;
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

#[CoversClass(BlackoutService::class)]
#[CoversClass(BlackoutInput::class)]
#[CoversClass(BlackoutController::class)]
#[CoversClass(BlackoutSerializer::class)]
#[CoversClass(BlackoutMapper::class)]
#[CoversClass(BlackoutTimeMapper::class)]
#[CoversClass(ReservationChecker::class)]
final class BlackoutServiceTest extends DatabaseTestCase {
	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $bob;
	private static IUser $facility;

	private BlackoutService $blackouts;
	private BookableResource $room;
	private BookableResource $lab;
	private BookableResource $annexRoom;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$testUsers->group('facility');
		self::$alice = self::$testUsers->user('alice');
		self::$bob = self::$testUsers->user('bob');
		self::$facility = self::$testUsers->user('facility', ['facility']);
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->blackouts = Server::get(BlackoutService::class);
		$office = $this->schedule('Office');
		$this->room = $this->fixtures->resource($office, 'Board room');
		$this->lab = $this->fixtures->resource($office, 'Lab', ResourceStatus::Hidden);
		$this->annexRoom = $this->fixtures->resource($this->schedule('Annex'), 'Annex room');
		Server::get(PermissionService::class)->setAdminGroups(AdminScope::Schedule, $office->getId(), [self::$testUsers->groupId('facility')]);
		Server::get(PermissionService::class)->setAdminGroups(AdminScope::Resource, $this->annexRoom->getId(), [self::$testUsers->groupId('facility')]);
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testKeptReservationsStayButNewBookingsAreRefused(): void {
		$booking = $this->book('10:00', '11:00');

		$result = $this->blackouts->create(self::$facility, $this->input(['recurrence' => ['type' => 'daily', 'count' => 2]]));

		self::assertSame('Maintenance', $result->snapshot->blackout->getTitle());
		self::assertSame([$this->room->getId()], $result->snapshot->resourceIds);
		self::assertSame(2, $result->snapshot->occurrences);
		self::assertSame([], $result->cancelled);
		self::assertSame([$this->firstId($booking)], array_map(static fn ($c): int => $c->reservationId, $result->kept));
		self::assertSame('Sync', $result->kept[0]->title);
		self::assertCount(1, Server::get(ReservationService::class)->snapshot($booking->series->getId())->reservations);

		try {
			$this->book('10:00', '11:00', '2027-01-12');
			self::fail('The blackout should refuse the booking');
		} catch (RuleViolationException $e) {
			self::assertSame([BlackoutRule::CODE], array_map(static fn ($v): string => $v->code, $e->violations));
		}
		$this->book('10:00', '11:00', '2027-01-13');
	}

	public function testCancelledReservationsAreReleased(): void {
		$booking = $this->book('10:00', '11:00');
		$untouched = $this->book('14:00', '15:00');

		self::assertCount(1, $this->blackouts->conflicts(self::$facility, $this->input()));
		$result = $this->blackouts->create(self::$facility, $this->input(['conflicts' => 'cancel']));

		self::assertSame([$this->firstId($booking)], array_map(static fn ($c): int => $c->reservationId, $result->cancelled));
		self::assertSame([], $result->kept);
		self::assertSame([], $this->reservationsOf($booking));
		self::assertCount(1, $this->reservationsOf($untouched));
	}

	public function testOnlyAdministratorsOfEveryResourceManageBlackouts(): void {
		$this->assertThrows(ForbiddenException::class, fn () => $this->blackouts->create(self::$bob, $this->input()));
		$this->assertThrows(ValidationException::class, fn () => $this->blackouts->create(self::$facility, $this->input(['resourceIds' => [$this->room->getId(), $this->annexRoom->getId()]])));
		$this->assertThrows(ValidationException::class, fn () => $this->blackouts->create(self::$facility, $this->input(['resourceIds' => [PHP_INT_MAX]])));
		$this->assertThrows(ValidationException::class, fn () => $this->blackouts->create(self::$facility, $this->input(['recurrence' => ['type' => 'daily', 'interval' => 1000, 'count' => 2]])));
		$this->assertThrows(ValidationException::class, fn () => BlackoutInput::fromArray(['resourceIds' => [], 'title' => '', 'start' => '2027-01-11T12:00:00+01:00', 'end' => '2027-01-11T10:00:00+01:00', 'recurrence' => ['type' => 'nope']]));

		$blackout = $this->blackouts->create(self::$facility, $this->input())->snapshot->blackout;
		$this->assertThrows(ForbiddenException::class, fn () => $this->blackouts->update(self::$bob, $blackout->getId(), $this->input()));
		$this->assertThrows(ForbiddenException::class, fn () => $this->blackouts->delete(self::$bob, $blackout->getId()));
		$this->assertThrows(NotFoundException::class, fn () => $this->blackouts->delete(self::$facility, PHP_INT_MAX));
		self::assertSame([], $this->blackouts->list(self::$bob));
		self::assertSame([$blackout->getId()], array_map(static fn ($s): int => $s->blackout->getId(), $this->blackouts->list(self::$facility)));
	}

	public function testChangesAndDeletionsMoveTheBlockedTime(): void {
		$blackout = $this->blackouts->create(self::$facility, $this->input())->snapshot->blackout;
		$booking = $this->book('15:00', '16:00');

		$result = $this->blackouts->update(self::$facility, $blackout->getId(), $this->input(['start' => '2027-01-11T14:00:00+01:00', 'end' => '2027-01-11T17:00:00+01:00', 'title' => 'Painting']));
		self::assertSame('Painting', $result->snapshot->blackout->getTitle());
		self::assertSame([$this->firstId($booking)], array_map(static fn ($c): int => $c->reservationId, $result->kept));
		$this->book('10:00', '11:00');

		$this->blackouts->delete(self::$facility, $blackout->getId());
		self::assertSame([], Server::get(BlackoutTimeMapper::class)->findByBlackout($blackout->getId()));
		$this->book('14:00', '15:00');
	}

	public function testPeriodsAreShownForVisibleResources(): void {
		$this->blackouts->create(self::$facility, $this->input(['resourceIds' => [$this->room->getId(), $this->lab->getId()], 'recurrence' => ['type' => 'daily', 'count' => 2]]));

		$periods = $this->blackouts->periods(self::$alice, [$this->room->getId(), $this->lab->getId()], 1_799_620_000, 1_799_800_000);
		self::assertCount(2, $periods);
		self::assertSame([$this->room->getId()], $periods[0]->resourceIds);
		self::assertSame('Maintenance', $periods[0]->title);
		self::assertSame([$this->room->getId(), $this->lab->getId()], $this->blackouts->periods(self::$facility, [$this->room->getId(), $this->lab->getId()], 1_799_620_000, 1_799_700_000)[0]->resourceIds);
		$this->assertThrows(ValidationException::class, fn () => $this->blackouts->periods(self::$alice, [$this->room->getId()], 10, 5));
	}

	public function testDeletedResourcesLeaveTheirBlackouts(): void {
		$shared = $this->blackouts->create(self::$facility, $this->input(['resourceIds' => [$this->room->getId(), $this->lab->getId()]]))->snapshot->blackout;
		$single = $this->blackouts->create(self::$facility, $this->input(['resourceIds' => [$this->lab->getId()]]))->snapshot->blackout;

		Server::get(ResourceService::class)->delete($this->lab->getId());

		self::assertSame([$this->room->getId()], $this->blackouts->snapshot($this->blackouts->find($shared->getId()))->resourceIds);
		$this->assertThrows(NotFoundException::class, fn () => $this->blackouts->find($single->getId()));
	}

	public function testController(): void {
		$controller = Server::get(BlackoutController::class);
		$body = ['resourceIds' => [$this->room->getId()], 'title' => 'Maintenance', 'start' => '2027-01-11T09:00:00+01:00', 'end' => '2027-01-11T12:00:00+01:00'];
		$this->book('10:00', '11:00');

		TestUsers::signIn(self::$facility);
		self::assertCount(1, $this->data($controller->conflicts(...$body), Http::STATUS_OK));
		$created = $this->data($controller->create(...$body, recurrence: ['type' => 'daily', 'count' => 2]), Http::STATUS_CREATED);
		self::assertSame('2027-01-11T08:00:00+00:00', $created['blackout']['start'] ?? null);
		self::assertSame(['type' => 'daily', 'interval' => 1, 'count' => 2], $created['blackout']['recurrence'] ?? null);
		$kept = $created['kept'] ?? null;
		self::assertIsArray($kept);
		self::assertCount(1, $kept);
		$id = $created['blackout']['id'] ?? null;
		self::assertIsInt($id);
		self::assertCount(1, $this->data($controller->index(), Http::STATUS_OK));
		$this->data($controller->update($id, ...array_replace($body, ['title' => 'Renamed']), conflicts: 'cancel'), Http::STATUS_OK);
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->create(...array_replace($body, ['title' => '']))->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->conflicts(...array_replace($body, ['title' => '']))->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->update($id, ...array_replace($body, ['title' => '']))->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->update(PHP_INT_MAX, ...$body)->getStatus());

		TestUsers::signIn(self::$alice);
		$periods = $this->data($controller->periods([(string)$this->room->getId(), 'x'], '2027-01-11T00:00:00+01:00', '2027-01-13T00:00:00+01:00'), Http::STATUS_OK);
		// The update did not repeat the recurrence, so a single occurrence is left.
		self::assertSame(['Renamed'], array_column($periods, 'title'));
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->periods([], 'yesterday-ish', 'tomorrow-ish')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->create(...$body)->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->conflicts(...$body)->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->update($id, ...$body)->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->destroy($id)->getStatus());

		TestUsers::signIn(self::$facility);
		self::assertSame(Http::STATUS_NO_CONTENT, $controller->destroy($id)->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->destroy($id)->getStatus());

		TestUsers::signIn(null);
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->index()->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->periods([], '2027-01-11T00:00:00Z', '2027-01-12T00:00:00Z')->getStatus());
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function input(array $overrides = []): BlackoutInput {
		return BlackoutInput::fromArray($overrides + [
			'resourceIds' => [$this->room->getId()],
			'title' => 'Maintenance',
			'start' => '2027-01-11T09:00:00+01:00',
			'end' => '2027-01-11T12:00:00+01:00',
		]);
	}

	private function schedule(string $name): \OCA\Interspace\Db\Schedule {
		return Server::get(ScheduleService::class)->create(ScheduleInput::fromArray([
			'name' => $name, 'timezone' => 'Europe/Berlin',
			'slots' => array_map(static fn (int $start): array => ['startMinute' => $start, 'endMinute' => $start + 60], range(480, 1020, 60)),
		]));
	}

	private function book(string $start, string $end, string $day = '2027-01-11'): SeriesSnapshot {
		return Server::get(ReservationService::class)->create(self::$alice, ReservationInput::fromArray([
			'resourceIds' => [$this->room->getId()],
			'title' => 'Sync',
			'start' => "{$day}T{$start}:00+01:00",
			'end' => "{$day}T{$end}:00+01:00",
		]));
	}

	private function firstId(SeriesSnapshot $snapshot): int {
		return ($snapshot->reservations[0] ?? self::fail('No occurrence'))->getId();
	}

	/**
	 * @return list<\OCA\Interspace\Db\Reservation>
	 */
	private function reservationsOf(SeriesSnapshot $snapshot): array {
		try {
			return Server::get(ReservationService::class)->snapshot($snapshot->series->getId())->reservations;
		} catch (NotFoundException) {
			return [];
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
