<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Controller\Serializer;

use OCA\Interspace\Controller\Serializer\AttributeSerializer;
use OCA\Interspace\Db\Attribute;
use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCA\Interspace\Domain\Enum\AttributeType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttributeSerializer::class)]
#[UsesClass(Attribute::class)]
#[UsesClass(AttributeEntity::class)]
#[UsesClass(AttributeType::class)]
final class AttributeSerializerTest extends TestCase {
	public function testAttributeUsesEnumKeys(): void {
		$attribute = Attribute::fromRow(['id' => '3', 'entity' => '3', 'type' => '3', 'label' => 'Size', 'required' => '0', 'pattern' => null, 'options' => '["S","L"]', 'admin_only' => '1', 'sort_order' => '1']);

		self::assertSame([
			'id' => 3,
			'entity' => 'resource_type',
			'type' => 'select',
			'label' => 'Size',
			'required' => false,
			'pattern' => null,
			'options' => ['S', 'L'],
			'adminOnly' => true,
			'sortOrder' => 1,
		], (new AttributeSerializer())->attribute($attribute));
	}
}
