<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\Db\SlotMapper;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ScheduleService::class)]
final class ScheduleServiceTest extends DatabaseTestCase {
	private ScheduleService $service;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->service = Server::get(ScheduleService::class);
	}

	public function testCreatePersistsScheduleAndLayout(): void {
		$schedule = $this->service->create($this->input('Main', [
			['startMinute' => 480, 'endMinute' => 720],
			['weekday' => 6, 'startMinute' => 600, 'endMinute' => 660, 'bookable' => false, 'label' => 'Short'],
		]));

		$loaded = $this->service->find($schedule->getId());
		self::assertSame('Main', $loaded->getName());
		self::assertSame('Europe/Berlin', $loaded->getTimezone());
		self::assertGreaterThan(0, $loaded->getCreatedAt());

		$layout = $this->service->layout($schedule->getId());
		self::assertSame(480, $layout->slotsFor(IsoWeekday::Monday)[0]->startMinute);
		self::assertSame('Short', $layout->slotsFor(IsoWeekday::Saturday)[0]->label);
		self::assertFalse($layout->slotsFor(IsoWeekday::Saturday)[0]->bookable);
		self::assertContains($schedule->getId(), array_map(static fn ($s): int => $s->getId(), $this->service->findAll()));
	}

	public function testUpdateReplacesTheLayout(): void {
		$schedule = $this->service->create($this->input('Main', [['startMinute' => 480, 'endMinute' => 720]]));

		$updated = $this->service->update($schedule->getId(), $this->input('Renamed', [['startMinute' => 540, 'endMinute' => 600], ['startMinute' => 600, 'endMinute' => 660]]));

		self::assertSame('Renamed', $updated->getName());
		self::assertSame([540, 600], array_map(static fn ($slot): int => $slot->startMinute, $this->service->layout($schedule->getId())->slots));
	}

	public function testDeleteRemovesScheduleAndSlots(): void {
		$schedule = $this->service->create($this->input('Temporary', [['startMinute' => 0, 'endMinute' => 60]]));

		$this->service->delete($schedule->getId());

		self::assertSame([], Server::get(SlotMapper::class)->findBySchedule($schedule->getId()));
		$this->expectException(NotFoundException::class);
		$this->service->find($schedule->getId());
	}

	public function testDeleteIsRefusedWhileResourcesExist(): void {
		$schedule = $this->service->create($this->input('Busy', [['startMinute' => 0, 'endMinute' => 60]]));
		$this->fixtures->resource($schedule);

		$this->expectException(ConflictException::class);
		$this->service->delete($schedule->getId());
	}

	public function testUnknownSchedulesAreNotFound(): void {
		$this->expectException(NotFoundException::class);
		$this->service->update(PHP_INT_MAX, $this->input('X', [['startMinute' => 0, 'endMinute' => 60]]));
	}

	public function testGenerateSlotsInTheScheduleTimeZone(): void {
		$schedule = $this->service->create($this->input('Main', [['startMinute' => 480, 'endMinute' => 540]]));

		$slots = $this->service->generateSlots($schedule->getId(), '2026-11-20', 2);

		self::assertSame(['2026-11-20T08:00:00+01:00', '2026-11-21T08:00:00+01:00'], array_map(static fn ($slot): string => $slot->start->format(DATE_ATOM), $slots));
	}

	public function testGenerateSlotsRejectsInvalidRanges(): void {
		$schedule = $this->service->create($this->input('Main', [['startMinute' => 480, 'endMinute' => 540]]));

		$this->expectException(ValidationException::class);
		$this->service->generateSlots($schedule->getId(), '2026-11-20', 0);
	}

	/**
	 * @param list<array<string, mixed>> $slots
	 */
	private function input(string $name, array $slots): ScheduleInput {
		return ScheduleInput::fromArray(['name' => $name, 'timezone' => 'Europe/Berlin', 'slots' => $slots]);
	}
}
