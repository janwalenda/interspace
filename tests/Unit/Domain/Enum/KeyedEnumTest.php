<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Enum;

use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\KeyedEnum;
use OCA\Interspace\Domain\Enum\ParticipantRole;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

#[CoversTrait(KeyedEnum::class)]
#[CoversClass(AdminScope::class)]
#[CoversClass(ResourceStatus::class)]
#[CoversClass(PermissionLevel::class)]
#[CoversClass(PrincipalType::class)]
#[CoversClass(ReservationStatus::class)]
#[CoversClass(ParticipantRole::class)]
final class KeyedEnumTest extends TestCase {
	public function testKeysAreStableSnakeCaseNames(): void {
		self::assertSame(['available', 'unavailable', 'hidden'], ResourceStatus::keys());
		self::assertSame(['view', 'book'], PermissionLevel::keys());
		self::assertSame(['user', 'group'], PrincipalType::keys());
		self::assertSame(['approved', 'pending', 'rejected', 'cancelled'], ReservationStatus::keys());
		self::assertSame(['participant', 'invitee', 'guest'], ParticipantRole::keys());
		self::assertSame(['app', 'schedule', 'resource', 'area'], AdminScope::keys());
	}

	public function testFromKeyRoundTripsAndRejectsUnknownKeys(): void {
		foreach (ResourceStatus::cases() as $status) {
			self::assertSame($status, ResourceStatus::fromKey($status->key()));
		}
		self::assertNull(ResourceStatus::fromKey('Available'));
		self::assertNull(PermissionLevel::fromKey(''));
	}

	public function testOnlyAppScopeHasNoScopeId(): void {
		self::assertFalse(AdminScope::App->needsScopeId());
		self::assertTrue(AdminScope::Schedule->needsScopeId());
		self::assertTrue(AdminScope::Resource->needsScopeId());
	}
}
