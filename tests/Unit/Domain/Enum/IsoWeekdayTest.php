<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Enum;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(IsoWeekday::class)]
final class IsoWeekdayTest extends TestCase {
	/**
	 * @return iterable<string, array{string, non-empty-string, IsoWeekday}>
	 */
	public static function dateProvider(): iterable {
		yield 'monday' => ['2026-11-16 00:00', 'UTC', IsoWeekday::Monday];
		yield 'sunday' => ['2026-11-22 23:59', 'UTC', IsoWeekday::Sunday];
		// The same instant is Sunday in Berlin but still Saturday in New York.
		yield 'time zone of the date counts' => ['2026-11-22 03:00', 'Europe/Berlin', IsoWeekday::Sunday];
		yield 'leap day' => ['2028-02-29 12:00', 'UTC', IsoWeekday::Tuesday];
	}

	/**
	 * @param non-empty-string $timezone
	 */
	#[DataProvider('dateProvider')]
	public function testFromDateUsesIsoNumbering(string $date, string $timezone, IsoWeekday $expected): void {
		self::assertSame($expected, IsoWeekday::fromDate(new DateTimeImmutable($date, new DateTimeZone($timezone))));
	}

	public function testFromDateRespectsTimeZoneConversion(): void {
		$berlinSunday = new DateTimeImmutable('2026-11-22 03:00', new DateTimeZone('Europe/Berlin'));

		self::assertSame(IsoWeekday::Saturday, IsoWeekday::fromDate($berlinSunday->setTimezone(new DateTimeZone('America/New_York'))));
	}
}
