<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Db;

use OCA\Interspace\Db\CalendarToken;
use OCA\Interspace\Db\CalendarTokenMapper;
use OCA\Interspace\Db\Participant;
use OCA\Interspace\Db\ParticipantMapper;
use OCA\Interspace\Db\ReservationSeriesMapper;
use OCA\Interspace\Db\SeriesResource;
use OCA\Interspace\Db\SeriesResourceMapper;
use OCA\Interspace\Domain\Enum\CalendarTokenScope;
use OCA\Interspace\Domain\Enum\ParticipantRole;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCA\Interspace\Tests\Integration\Fixtures;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ReservationSeriesMapper::class)]
#[CoversClass(SeriesResourceMapper::class)]
#[CoversClass(ParticipantMapper::class)]
#[CoversClass(CalendarTokenMapper::class)]
final class SeriesMapperTest extends DatabaseTestCase {
	public function testFindSeriesByReference(): void {
		$series = $this->fixtures->series([], []);

		$found = Server::get(ReservationSeriesMapper::class)->findByReference($series->getReference());

		self::assertSame($series->getId(), $found->getId());
		self::assertSame('alice', $found->getOwnerUid());
	}

	public function testFindSeriesByUnknownReferenceThrows(): void {
		$this->expectException(DoesNotExistException::class);
		Server::get(ReservationSeriesMapper::class)->findByReference('does-not-exist');
	}

	public function testSeriesResourcesAreOrderedAndDeletedPerSeries(): void {
		$mapper = Server::get(SeriesResourceMapper::class);
		$schedule = $this->fixtures->schedule();
		$second = $this->fixtures->resource($schedule, 'B');
		$first = $this->fixtures->resource($schedule, 'A');
		$series = $this->fixtures->series([$first, $second], []);
		$other = $this->fixtures->series([$first], []);

		$resourceIds = array_map(static fn (SeriesResource $l): int => $l->getResourceId(), $mapper->findBySeries($series->getId()));
		$expected = [$first->getId(), $second->getId()];
		sort($expected);
		self::assertSame($expected, $resourceIds);

		self::assertSame(2, $mapper->deleteBySeries($series->getId()));
		self::assertCount(1, $mapper->findBySeries($other->getId()));
	}

	public function testParticipantsPerSeriesAndCleanupByUser(): void {
		$mapper = Server::get(ParticipantMapper::class);
		$series = $this->fixtures->series([], []);
		$other = $this->fixtures->series([], []);
		$this->participant($series->getId(), ParticipantRole::Participant, 'bob', null);
		$this->participant($series->getId(), ParticipantRole::Guest, null, 'guest@example.com');
		$this->participant($other->getId(), ParticipantRole::Invitee, 'bob', null);

		$roles = array_map(static fn (Participant $p): ParticipantRole => $p->getParticipantRole(), $mapper->findBySeries($series->getId()));
		self::assertSame([ParticipantRole::Participant, ParticipantRole::Guest], $roles);

		self::assertSame(2, $mapper->deleteByUser('bob'));
		self::assertSame(1, $mapper->deleteBySeries($series->getId()));
		self::assertSame([], $mapper->findBySeries($other->getId()));
	}

	public function testCalendarTokensByTokenAndOwner(): void {
		$mapper = Server::get(CalendarTokenMapper::class);
		$older = $this->token('alice', 'token-old', Fixtures::NOW - 10);
		$newer = $this->token('alice', 'token-new', Fixtures::NOW);
		$this->token('bob', 'token-bob', Fixtures::NOW);

		self::assertSame($newer->getId(), $mapper->findByToken('token-new')->getId());
		self::assertSame(
			[$older->getId(), $newer->getId()],
			array_map(static fn (CalendarToken $t): int => $t->getId(), $mapper->findByOwner('alice')),
		);

		self::assertSame(2, $mapper->deleteByOwner('alice'));
		self::assertSame([], $mapper->findByOwner('alice'));
		$this->expectException(DoesNotExistException::class);
		$mapper->findByToken('token-old');
	}

	private function participant(int $seriesId, ParticipantRole $role, ?string $userId, ?string $email): void {
		$participant = new Participant();
		$participant->setSeriesId($seriesId);
		$participant->setParticipantRole($role);
		$participant->setUserId($userId);
		$participant->setEmail($email);
		Server::get(ParticipantMapper::class)->insert($participant);
	}

	private function token(string $owner, string $token, int $createdAt): CalendarToken {
		$entity = new CalendarToken();
		$entity->setOwnerUid($owner);
		$entity->setToken($token);
		$entity->setCalendarTokenScope(CalendarTokenScope::User);
		$entity->setCreatedAt($createdAt);
		return Server::get(CalendarTokenMapper::class)->insert($entity);
	}
}
