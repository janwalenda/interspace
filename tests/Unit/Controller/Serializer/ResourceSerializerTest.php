<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Controller\Serializer;

use OCA\Interspace\Controller\Serializer\ResourceSerializer;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\Permission;
use OCA\Interspace\Db\ResourceGroup;
use OCA\Interspace\Db\ResourceType;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ResourceSerializer::class)]
#[UsesClass(BookableResource::class)]
#[UsesClass(Permission::class)]
#[UsesClass(ResourceType::class)]
#[UsesClass(ResourceGroup::class)]
#[UsesClass(PermissionLevel::class)]
#[UsesClass(PrincipalType::class)]
#[UsesClass(ResourceStatus::class)]
final class ResourceSerializerTest extends TestCase {
	public function testResourceUsesEnumKeysAndIncludesAccess(): void {
		$resource = BookableResource::fromRow(['id' => '3', 'schedule_id' => '1', 'name' => 'Room', 'status' => '3', 'buffer_time' => '10', 'requires_approval' => '1']);

		$data = (new ResourceSerializer())->resource($resource, PermissionLevel::View, false);

		self::assertSame(3, $data['id']);
		self::assertSame('hidden', $data['status']);
		self::assertSame(10, $data['bufferTime']);
		self::assertTrue($data['requiresApproval']);
		self::assertSame('view', $data['access']);
		self::assertFalse($data['isAdmin']);
		self::assertSame([], $data['attributes']);
		self::assertNull((new ResourceSerializer())->resource($resource, null, true)['access']);
	}

	public function testPermissionTypeAndGroup(): void {
		$serializer = new ResourceSerializer();

		self::assertSame(['type' => 'group', 'id' => 'staff', 'level' => 'book'], $serializer->permission(Permission::fromRow(['id' => '1', 'resource_id' => '1', 'principal_type' => '2', 'principal_id' => 'staff', 'level' => '2'])));
		self::assertSame(['id' => 4, 'name' => 'Room', 'description' => null, 'attributes' => [['attributeId' => 3, 'value' => 'Floor plan']]], $serializer->type(ResourceType::fromRow(['id' => '4', 'name' => 'Room', 'description' => null]), [['attributeId' => 3, 'value' => 'Floor plan']]));
		self::assertSame(['id' => 5, 'name' => 'Floor', 'parentId' => 2], $serializer->group(ResourceGroup::fromRow(['id' => '5', 'name' => 'Floor', 'parent_id' => '2'])));
	}
}
