<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Controller\Serializer;

use OCA\Interspace\Controller\Serializer\AccessorySerializer;
use OCA\Interspace\Db\Accessory;
use OCA\Interspace\Db\ResourceAccessory;
use OCA\Interspace\Service\AccessoryDetails;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessorySerializer::class)]
#[CoversClass(AccessoryDetails::class)]
#[UsesClass(Accessory::class)]
#[UsesClass(ResourceAccessory::class)]
final class AccessorySerializerTest extends TestCase {
	public function testAccessoryWithBindings(): void {
		$details = new AccessoryDetails(
			Accessory::fromRow(['id' => '4', 'name' => 'Projector', 'description' => 'HDMI only', 'quantity' => '3']),
			[ResourceAccessory::fromRow(['id' => '1', 'accessory_id' => '4', 'resource_id' => '9', 'min_quantity' => null, 'max_quantity' => '2'])],
		);

		self::assertSame([
			'id' => 4,
			'name' => 'Projector',
			'description' => 'HDMI only',
			'quantity' => 3,
			'resources' => [['resourceId' => 9, 'minQuantity' => null, 'maxQuantity' => 2]],
		], (new AccessorySerializer())->accessory($details));
	}

	public function testUnlimitedAccessoryForEveryResource(): void {
		$details = new AccessoryDetails(Accessory::fromRow(['id' => '5', 'name' => 'Flip chart', 'description' => null, 'quantity' => null]), []);

		$data = (new AccessorySerializer())->accessory($details);

		self::assertNull($data['quantity']);
		self::assertSame([], $data['resources']);
	}
}
