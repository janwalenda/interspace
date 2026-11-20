<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\Calendar\CalendarData;
use OCA\Interspace\Controller\CalendarController;
use OCA\Interspace\Controller\CalendarTokenController;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\CalendarToken;
use OCA\Interspace\Db\CalendarTokenMapper;
use OCA\Interspace\Domain\Enum\CalendarTokenScope;
use OCA\Interspace\Domain\Enum\ChangeScope;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Exception\ForbiddenException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\CalendarFeedService;
use OCA\Interspace\Service\Input\PermissionInput;
use OCA\Interspace\Service\Input\ReservationInput;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\ReservationService;
use OCA\Interspace\Service\ResourceService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\Fixtures;
use OCA\Interspace\Tests\Integration\TestUsers;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\Config\IUserConfig;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CalendarFeedService::class)]
#[CoversClass(CalendarData::class)]
#[CoversClass(CalendarController::class)]
#[CoversClass(CalendarTokenController::class)]
final class CalendarFeedServiceTest extends DatabaseTestCase {
	private static TestUsers $testUsers;
	private static IUser $alice;
	private static IUser $bob;
	private static IUser $carol;

	private CalendarFeedService $feeds;
	private BookableResource $room;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::$testUsers = new TestUsers();
		self::$alice = self::$testUsers->user('alice');
		self::$bob = self::$testUsers->user('bob');
		self::$carol = self::$testUsers->user('carol');
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		self::$testUsers->cleanUp();
	}

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->feeds = Server::get(CalendarFeedService::class);
		$schedule = Server::get(ScheduleService::class)->create(ScheduleInput::fromArray([
			'name' => 'Office', 'timezone' => 'Europe/Berlin',
			'slots' => array_map(static fn (int $start): array => ['startMinute' => $start, 'endMinute' => $start + 60], range(480, 1020, 60)),
		]));
		$this->room = $this->fixtures->resource($schedule, 'Board room');
	}

	#[\Override]
	protected function tearDown(): void {
		TestUsers::signIn(null);
		parent::tearDown();
	}

	public function testSingleReservationExportIsLimitedToPeopleWhoMaySeeIt(): void {
		$series = $this->book(self::$alice, 'Strategy', '10:00', ['participants' => [self::$bob->getUID()]]);
		$id = $this->firstId($series);

		self::assertStringContainsString('SUMMARY:Strategy', $this->feeds->reservationIcs(self::$alice, $id));
		self::assertStringContainsString('LOCATION:Board room', $this->feeds->reservationIcs(self::$bob, $id));
		$this->assertThrows(NotFoundException::class, fn () => $this->feeds->reservationIcs(self::$carol, $id));
	}

	public function testUserFeedContainsOwnAndParticipatingReservations(): void {
		$this->book(self::$alice, 'Own', '09:00', []);
		$this->book(self::$bob, 'Invited', '11:00', ['invitees' => [self::$alice->getUID()]]);
		$this->book(self::$bob, 'Foreign', '13:00', []);
		$beyondWindow = $this->book(self::$alice, 'Next year', '09:00', [], '2028-06-12');

		$feed = $this->feeds->feed($this->token(self::$alice, CalendarTokenScope::User)->getToken());

		self::assertStringContainsString('SUMMARY:Own', $feed);
		self::assertStringContainsString('SUMMARY:Invited', $feed);
		self::assertStringNotContainsString('Foreign', $feed);
		self::assertStringNotContainsString($beyondWindow->series->getReference(), $feed);
		self::assertStringContainsString('X-WR-CALNAME:Interspace', $feed);
	}

	public function testResourceFeedHidesDetailsOfOtherPeoplesReservations(): void {
		$this->book(self::$alice, 'Own meeting', '09:00', []);
		$this->book(self::$bob, 'Confidential', '11:00', []);
		$cancelled = $this->book(self::$bob, 'Cancelled', '13:00', []);
		Server::get(ReservationService::class)->delete(self::$bob, $this->firstId($cancelled), ChangeScope::All);

		$feed = $this->feeds->feed($this->token(self::$alice, CalendarTokenScope::Resource, $this->room->getId())->getToken());

		self::assertStringContainsString('SUMMARY:Own meeting', $feed);
		self::assertStringContainsString('SUMMARY:' . CalendarData::ANONYMOUS_TITLE, $feed);
		self::assertStringNotContainsString('Confidential', $feed);
		self::assertStringNotContainsString('Cancelled', $feed);
		self::assertSame(2, substr_count($feed, 'BEGIN:VEVENT'));
		self::assertStringContainsString('X-WR-CALNAME:Board room', $feed);
	}

	public function testHiddenDetailsAreLabelledInTheFeedOwnersLanguage(): void {
		$this->book(self::$bob, 'Confidential', '11:00', []);
		$config = Server::get(IUserConfig::class);
		$config->setValueString(self::$alice->getUID(), 'core', 'lang', 'de');
		try {
			$feed = $this->feeds->feed($this->token(self::$alice, CalendarTokenScope::Resource, $this->room->getId())->getToken());
		} finally {
			$config->deleteUserConfig(self::$alice->getUID(), 'core', 'lang');
		}

		self::assertStringContainsString('SUMMARY:Reserviert', $feed);
		self::assertStringNotContainsString('Confidential', $feed);
	}

	public function testTokenLifecycle(): void {
		$token = $this->token(self::$alice, CalendarTokenScope::User);
		self::assertMatchesRegularExpression('/^[A-Za-z0-9]{' . CalendarFeedService::TOKEN_LENGTH . '}$/', $token->getToken());
		self::assertSame([$token->getId()], array_map(static fn (CalendarToken $t): int => $t->getId(), $this->feeds->tokensOf(self::$alice)));

		$this->assertThrows(ForbiddenException::class, fn () => $this->feeds->revokeToken(self::$bob, $token->getId()));
		$this->feeds->revokeToken(self::$alice, $token->getId());
		$this->assertThrows(NotFoundException::class, fn () => $this->feeds->feed($token->getToken()));
		$this->assertThrows(NotFoundException::class, fn () => $this->feeds->revokeToken(self::$alice, $token->getId()));
	}

	public function testResourceFeedsNeedAVisibleResource(): void {
		$this->assertThrows(ValidationException::class, fn () => $this->token(self::$alice, CalendarTokenScope::Resource));
		Server::get(ResourceService::class)->setPermissions($this->room->getId(), [new PermissionInput(PrincipalType::User, self::$bob->getUID(), PermissionLevel::View)]);
		$this->assertThrows(ValidationException::class, fn () => $this->token(self::$alice, CalendarTokenScope::Resource, $this->room->getId()));

		$token = $this->token(self::$bob, CalendarTokenScope::Resource, $this->room->getId());
		Server::get(ResourceService::class)->setPermissions($this->room->getId(), [new PermissionInput(PrincipalType::User, self::$carol->getUID(), PermissionLevel::View)]);
		// Bob lost access, so his feed stops working.
		$this->assertThrows(NotFoundException::class, fn () => $this->feeds->feed($token->getToken()));
	}

	public function testFeedsOfDeletedOwnersAndUnknownTokensAreNotFound(): void {
		$orphan = new CalendarToken();
		$orphan->setToken('orphan' . bin2hex(random_bytes(8)));
		$orphan->setOwnerUid('deleted-' . bin2hex(random_bytes(4)));
		$orphan->setCreatedAt(Fixtures::NOW);
		Server::get(CalendarTokenMapper::class)->insert($orphan);

		$this->assertThrows(NotFoundException::class, fn () => $this->feeds->feed($orphan->getToken()));
		$this->assertThrows(NotFoundException::class, fn () => $this->feeds->feed('unknown'));
	}

	public function testControllers(): void {
		$id = $this->firstId($this->book(self::$alice, 'Download me', '10:00', []));
		$calendar = Server::get(CalendarController::class);
		$tokens = Server::get(CalendarTokenController::class);

		TestUsers::signIn(self::$alice);
		$download = $calendar->download($id);
		self::assertInstanceOf(DataDownloadResponse::class, $download);
		self::assertSame('text/calendar', $download->getHeaders()['Content-Type'] ?? null);
		self::assertStringContainsString('SUMMARY:Download me', $download->render());
		self::assertSame(Http::STATUS_NOT_FOUND, $calendar->download(PHP_INT_MAX)->getStatus());

		$created = $tokens->create('user');
		self::assertSame(Http::STATUS_CREATED, $created->getStatus());
		$url = $created->getData()['url'] ?? '';
		self::assertStringContainsString('/apps/interspace/feed/', $url);
		self::assertSame(Http::STATUS_BAD_REQUEST, $tokens->create('everything')->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $tokens->create('resource')->getStatus());
		self::assertCount(1, $tokens->index()->getData());

		$secret = basename($url, '.ics');
		TestUsers::signIn(null);
		$feed = $calendar->feed($secret);
		self::assertSame(Http::STATUS_OK, $feed->getStatus());
		$unknown = $calendar->feed('wrongtoken');
		self::assertSame(Http::STATUS_NOT_FOUND, $unknown->getStatus());
		self::assertTrue($unknown->isThrottled());
		self::assertSame(Http::STATUS_NOT_FOUND, $calendar->download($id)->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $tokens->index()->getStatus());

		TestUsers::signIn(self::$bob);
		$tokenId = $created->getData()['id'] ?? 0;
		self::assertSame(Http::STATUS_FORBIDDEN, $tokens->destroy($tokenId)->getStatus());
		TestUsers::signIn(self::$alice);
		self::assertSame(Http::STATUS_NO_CONTENT, $tokens->destroy($tokenId)->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $tokens->destroy($tokenId)->getStatus());
	}

	/**
	 * @param array<string, mixed> $extra
	 */
	private function book(IUser $owner, string $title, string $start, array $extra, string $day = '2027-01-11'): SeriesSnapshot {
		$end = sprintf('%02d:00', (int)substr($start, 0, 2) + 1);
		return Server::get(ReservationService::class)->create($owner, ReservationInput::fromArray($extra + [
			'resourceIds' => [$this->room->getId()],
			'title' => $title,
			'start' => "{$day}T{$start}:00+01:00",
			'end' => "{$day}T{$end}:00+01:00",
		]));
	}

	private function token(IUser $user, CalendarTokenScope $scope, ?int $resourceId = null): CalendarToken {
		return $this->feeds->createToken($user, $scope, $resourceId);
	}

	private function firstId(SeriesSnapshot $snapshot): int {
		return ($snapshot->reservations[0] ?? self::fail('No occurrence'))->getId();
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
