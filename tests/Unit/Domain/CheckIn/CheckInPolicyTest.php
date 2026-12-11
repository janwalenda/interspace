<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\CheckIn;

use OCA\Interspace\Domain\CheckIn\CheckInPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CheckInPolicy::class)]
final class CheckInPolicyTest extends TestCase {
	private const START = 1_800_000_000;
	private const END = self::START + 3_600;

	public function testCheckInWindow(): void {
		$policy = new CheckInPolicy();

		self::assertFalse($policy->canCheckIn(self::START - 16 * 60, self::START, self::END, null));
		self::assertTrue($policy->canCheckIn(self::START - 15 * 60, self::START, self::END, null));
		self::assertTrue($policy->canCheckIn(self::END - 1, self::START, self::END, null));
		self::assertFalse($policy->canCheckIn(self::END, self::START, self::END, null));
		self::assertFalse($policy->canCheckIn(self::START, self::START, self::END, self::START - 60));
	}

	public function testCheckOutNeedsACheckIn(): void {
		$policy = new CheckInPolicy();

		self::assertFalse($policy->canCheckOut(self::START, self::END, null, null));
		self::assertTrue($policy->canCheckOut(self::START, self::END, self::START, null));
		self::assertFalse($policy->canCheckOut(self::START, self::END, self::START, self::START));
		self::assertFalse($policy->canCheckOut(self::END, self::END, self::START, null));
	}

	public function testRelease(): void {
		$policy = new CheckInPolicy();

		self::assertNull($policy->releaseAt(self::START, null));
		self::assertSame(self::START + 600, $policy->releaseAt(self::START, 10));
		self::assertFalse($policy->isReleaseDue(self::START + 599, self::START, self::END, 10, null));
		self::assertTrue($policy->isReleaseDue(self::START + 600, self::START, self::END, 10, null));
		self::assertFalse($policy->isReleaseDue(self::START + 600, self::START, self::END, 10, self::START));
		self::assertFalse($policy->isReleaseDue(self::END, self::START, self::END, 10, null));
		self::assertFalse($policy->isReleaseDue(self::START + 600, self::START, self::END, null, null));
	}
}
