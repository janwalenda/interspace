<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Waitlist;

use OCA\Interspace\Domain\Validation\ExistingBlackout;
use OCA\Interspace\Domain\Validation\ExistingBooking;
use OCA\Interspace\Domain\Waitlist\WaitlistMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WaitlistMatcher::class)]
#[UsesClass(ExistingBooking::class)]
#[UsesClass(ExistingBlackout::class)]
final class WaitlistMatcherTest extends TestCase {
	private const ROOM = 1;
	private const LAB = 2;
	private const START = 1_800_000_000;
	private const END = self::START + 3_600;

	public function testFreeWithoutOverlappingBookings(): void {
		$matcher = new WaitlistMatcher();

		self::assertTrue($matcher->isFree(self::ROOM, self::START, self::END, true, 0, [], []));
		// Bookings of other resources and bookings that only touch the time do not count.
		self::assertTrue($matcher->isFree(self::ROOM, self::START, self::END, true, 0, [
			new ExistingBooking(self::LAB, self::START, self::END),
			new ExistingBooking(self::ROOM, self::START - 3_600, self::START),
			new ExistingBooking(self::ROOM, self::END, self::END + 3_600),
		], []));
	}

	public function testBookedWhileAnyBookingOverlaps(): void {
		$matcher = new WaitlistMatcher();

		self::assertFalse($matcher->isFree(self::ROOM, self::START, self::END, true, 0, [new ExistingBooking(self::ROOM, self::START, self::END)], []));
		self::assertFalse($matcher->isFree(self::ROOM, self::START, self::END, true, 0, [new ExistingBooking(self::ROOM, self::END - 60, self::END + 3_600)], []));
		// Somebody freed the first half only.
		self::assertFalse($matcher->isFree(self::ROOM, self::START, self::END, true, 0, [new ExistingBooking(self::ROOM, self::START + 1_800, self::END)], []));
	}

	public function testBufferTimeKeepsNeighboursApart(): void {
		$matcher = new WaitlistMatcher();
		$before = [new ExistingBooking(self::ROOM, self::START - 3_600, self::START - 600)];

		self::assertTrue($matcher->isFree(self::ROOM, self::START, self::END, true, 10, $before, []));
		self::assertFalse($matcher->isFree(self::ROOM, self::START, self::END, true, 11, $before, []));
	}

	public function testBlackoutsAndUnavailableResources(): void {
		$matcher = new WaitlistMatcher();

		self::assertFalse($matcher->isFree(self::ROOM, self::START, self::END, true, 0, [], [new ExistingBlackout(self::ROOM, self::START + 60, self::START + 120, 'Cleaning')]));
		self::assertTrue($matcher->isFree(self::ROOM, self::START, self::END, true, 0, [], [new ExistingBlackout(self::LAB, self::START, self::END, 'Cleaning')]));
		self::assertFalse($matcher->isFree(self::ROOM, self::START, self::END, false, 0, [], []));
	}

	public function testRequestsAreOverOnceTheyStart(): void {
		$matcher = new WaitlistMatcher();

		self::assertFalse($matcher->isOver(self::START - 1, self::START));
		self::assertTrue($matcher->isOver(self::START, self::START));
	}
}
