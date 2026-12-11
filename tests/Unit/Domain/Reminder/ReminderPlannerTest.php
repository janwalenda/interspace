<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Reminder;

use OCA\Interspace\Domain\Reminder\DueReminder;
use OCA\Interspace\Domain\Reminder\ReminderCandidate;
use OCA\Interspace\Domain\Reminder\ReminderKind;
use OCA\Interspace\Domain\Reminder\ReminderPlanner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReminderPlanner::class)]
#[CoversClass(ReminderCandidate::class)]
#[CoversClass(DueReminder::class)]
final class ReminderPlannerTest extends TestCase {
	private const START = 1_800_000_000;
	private const END = self::START + 3_600;

	/**
	 * @return iterable<string, array{int|null, int|null, int, list<array{ReminderKind, int}>}>
	 */
	public static function nowProvider(): iterable {
		yield 'no reminders' => [null, null, self::START - 60, []];
		yield 'before the start reminder' => [30, null, self::START - 31 * 60, []];
		yield 'start reminder due' => [30, null, self::START - 30 * 60, [[ReminderKind::Start, self::START - 30 * 60]]];
		yield 'late job still reminds' => [30, null, self::START - 60, [[ReminderKind::Start, self::START - 30 * 60]]];
		yield 'not after the start' => [30, null, self::START, []];
		yield 'reminder at the start itself' => [0, null, self::START - 1, []];
		yield 'end reminder due' => [null, 10, self::END - 5 * 60, [[ReminderKind::End, self::END - 10 * 60]]];
		yield 'not after the end' => [null, 10, self::END, []];
		yield 'both due' => [120, 90, self::START - 30 * 60, [[ReminderKind::Start, self::START - 120 * 60], [ReminderKind::End, self::END - 90 * 60]]];
	}

	/**
	 * @param list<array{ReminderKind, int}> $expected
	 */
	#[DataProvider('nowProvider')]
	public function testDue(?int $beforeStart, ?int $beforeEnd, int $now, array $expected): void {
		$due = (new ReminderPlanner())->due([new ReminderCandidate(5, 2, self::START, self::END, $beforeStart, $beforeEnd)], $now);

		self::assertSame($expected, array_map(static fn (DueReminder $r): array => [$r->kind, $r->dueAt], $due));
		foreach ($due as $reminder) {
			self::assertSame([5, 2], [$reminder->reservationId, $reminder->seriesId]);
		}
	}
}
