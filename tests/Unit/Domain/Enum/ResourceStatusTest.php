<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Enum;

use OCA\Interspace\Domain\Enum\ResourceStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ResourceStatus::class)]
final class ResourceStatusTest extends TestCase {
	public function testOnlyAvailableResourcesAreBookable(): void {
		self::assertTrue(ResourceStatus::Available->isBookable());
		self::assertFalse(ResourceStatus::Unavailable->isBookable());
		self::assertFalse(ResourceStatus::Hidden->isBookable());
	}

	public function testPersistedValuesAreStable(): void {
		self::assertSame([1, 2, 3], array_map(static fn (ResourceStatus $s): int => $s->value, ResourceStatus::cases()));
	}
}
