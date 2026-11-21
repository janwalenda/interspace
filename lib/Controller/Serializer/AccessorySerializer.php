<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller\Serializer;

use OCA\Interspace\Db\ResourceAccessory;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\AccessoryDetails;

/**
 * Converts accessories into their API representation.
 *
 * @psalm-import-type InterspaceAccessory from ResponseDefinitions
 */
final class AccessorySerializer {
	/**
	 * @return InterspaceAccessory
	 */
	public function accessory(AccessoryDetails $details): array {
		$accessory = $details->accessory;
		return [
			'id' => $accessory->getId(),
			'name' => $accessory->getName(),
			'description' => $accessory->getDescription(),
			'quantity' => $accessory->getQuantity(),
			'resources' => array_map(static fn (ResourceAccessory $binding): array => [
				'resourceId' => $binding->getResourceId(),
				'minQuantity' => $binding->getMinQuantity(),
				'maxQuantity' => $binding->getMaxQuantity(),
			], $details->resources),
		];
	}
}
