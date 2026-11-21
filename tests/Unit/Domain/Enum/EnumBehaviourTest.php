<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Enum;

use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCA\Interspace\Domain\Enum\AttributeType;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReservationStatus::class)]
#[CoversClass(PermissionLevel::class)]
#[CoversClass(AttributeEntity::class)]
#[CoversClass(AttributeType::class)]
final class EnumBehaviourTest extends TestCase {
	public function testApprovedAndPendingReservationsBlockTheirTime(): void {
		self::assertSame([ReservationStatus::Approved, ReservationStatus::Pending], ReservationStatus::blocking());
		self::assertTrue(ReservationStatus::Approved->isBlocking());
		self::assertTrue(ReservationStatus::Pending->isBlocking());
		self::assertFalse(ReservationStatus::Rejected->isBlocking());
		self::assertFalse(ReservationStatus::Cancelled->isBlocking());
	}

	public function testPendingBlockingIsConfigurable(): void {
		self::assertSame([ReservationStatus::Approved], ReservationStatus::blocking(pendingBlocks: false));
		self::assertSame([ReservationStatus::Approved, ReservationStatus::Pending], ReservationStatus::visible());
	}

	public function testOnlyPendingReservationsCanBeDecided(): void {
		self::assertTrue(ReservationStatus::Pending->canTransitionTo(ReservationStatus::Approved));
		self::assertTrue(ReservationStatus::Pending->canTransitionTo(ReservationStatus::Rejected));
		self::assertFalse(ReservationStatus::Pending->canTransitionTo(ReservationStatus::Cancelled));
		self::assertFalse(ReservationStatus::Pending->canTransitionTo(ReservationStatus::Pending));
		foreach ([ReservationStatus::Approved, ReservationStatus::Rejected, ReservationStatus::Cancelled] as $status) {
			foreach (ReservationStatus::cases() as $target) {
				self::assertFalse($status->canTransitionTo($target), "{$status->name} -> {$target->name}");
			}
		}
	}

	public function testOnlyTextAttributesTakeAPattern(): void {
		self::assertSame([AttributeType::Text, AttributeType::Multiline], array_values(array_filter(AttributeType::cases(), static fn (AttributeType $t): bool => $t->supportsPattern())));
		self::assertSame(['text', 'multiline', 'select', 'checkbox', 'date'], AttributeType::keys());
		self::assertSame(['reservation', 'resource', 'resource_type'], AttributeEntity::keys());
	}

	public function testBookPermissionIncludesView(): void {
		self::assertTrue(PermissionLevel::Book->includes(PermissionLevel::View));
		self::assertTrue(PermissionLevel::Book->includes(PermissionLevel::Book));
		self::assertTrue(PermissionLevel::View->includes(PermissionLevel::View));
		self::assertFalse(PermissionLevel::View->includes(PermissionLevel::Book));
	}
}
