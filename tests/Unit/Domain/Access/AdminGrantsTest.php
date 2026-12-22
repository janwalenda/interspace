<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Access;

use OCA\Interspace\Domain\Access\AdminGrants;
use OCA\Interspace\Domain\Area\AreaTree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AdminGrants::class)]
#[UsesClass(AreaTree::class)]
final class AdminGrantsTest extends TestCase {
	private const STATE = 1;
	private const OFFICES = 2;
	private const DISTRICTS = 3;
	private const DISTRICT = 4;
	private const OTHER_STATE = 5;
	private const SCHEDULE = 10;
	private const RESOURCE = 20;

	private static function tree(): AreaTree {
		return new AreaTree([self::STATE => null, self::OFFICES => self::STATE, self::DISTRICTS => self::STATE, self::DISTRICT => self::DISTRICTS, self::OTHER_STATE => null]);
	}

	public function testAreaRightsAreInheritedDownwards(): void {
		$grants = new AdminGrants(false, self::tree(), [self::DISTRICTS]);

		self::assertTrue($grants->isAreaAdmin(self::DISTRICTS));
		self::assertTrue($grants->isAreaAdmin(self::DISTRICT));
		self::assertFalse($grants->isAreaAdmin(self::STATE), 'rights do not go upwards');
		self::assertFalse($grants->isAreaAdmin(self::OFFICES), 'rights do not reach sibling areas');
		self::assertFalse($grants->isAreaAdmin(self::OTHER_STATE));
		self::assertFalse($grants->isAreaAdmin(99));

		self::assertTrue($grants->isScheduleAdmin(self::SCHEDULE, self::DISTRICT));
		self::assertFalse($grants->isScheduleAdmin(self::SCHEDULE, self::OFFICES));
		self::assertFalse($grants->isScheduleAdmin(self::SCHEDULE, null), 'schedules without an area stay with app administrators');
		self::assertTrue($grants->isResourceAdmin(self::RESOURCE, self::SCHEDULE, self::DISTRICT));
		self::assertFalse($grants->isResourceAdmin(self::RESOURCE, self::SCHEDULE, self::OFFICES));

		self::assertSame([self::DISTRICTS, self::DISTRICT], $grants->administeredAreaIds());
		self::assertTrue($grants->administersAnything());
	}

	public function testDirectScheduleAndResourceRights(): void {
		$grants = new AdminGrants(false, self::tree(), [], [self::SCHEDULE], [self::RESOURCE]);

		self::assertTrue($grants->isScheduleAdmin(self::SCHEDULE, self::OFFICES));
		self::assertFalse($grants->isScheduleAdmin(11, self::OFFICES));
		self::assertFalse($grants->isAreaAdmin(self::OFFICES), 'a schedule administrator does not administer its area');
		self::assertTrue($grants->isResourceAdmin(self::RESOURCE, 11, null));
		self::assertTrue($grants->isResourceAdmin(21, self::SCHEDULE, null), 'resources of an administered schedule');
		self::assertFalse($grants->isResourceAdmin(21, 11, null));
		self::assertSame([], $grants->administeredAreaIds());
		self::assertSame([self::RESOURCE], $grants->directResourceIds());
		self::assertTrue($grants->administersAnything());
	}

	public function testAppAdministratorsAdministerEverything(): void {
		$grants = new AdminGrants(true, self::tree());

		self::assertTrue($grants->isAreaAdmin(self::OTHER_STATE));
		self::assertTrue($grants->isScheduleAdmin(self::SCHEDULE, null));
		self::assertTrue($grants->isResourceAdmin(self::RESOURCE, self::SCHEDULE, null));
		self::assertSame([1, 2, 3, 4, 5], $grants->administeredAreaIds());
		self::assertTrue($grants->administersAnything());
	}

	public function testUsersWithoutAssignmentsAdministerNothing(): void {
		$grants = new AdminGrants(false, self::tree());

		self::assertFalse($grants->isAreaAdmin(self::STATE));
		self::assertFalse($grants->isScheduleAdmin(self::SCHEDULE, self::STATE));
		self::assertSame([], $grants->administeredAreaIds());
		self::assertSame([], $grants->directResourceIds());
		self::assertFalse($grants->administersAnything());
	}
}
