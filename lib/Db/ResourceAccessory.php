<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Binds an accessory to a resource. Accessories without bindings go with every resource; bound
 * ones only with their resources, optionally with a minimum and maximum quantity per reservation.
 *
 * @method int getAccessoryId()
 * @method void setAccessoryId(int $accessoryId)
 * @method int getResourceId()
 * @method void setResourceId(int $resourceId)
 * @method ?int getMinQuantity()
 * @method void setMinQuantity(?int $minQuantity)
 * @method ?int getMaxQuantity()
 * @method void setMaxQuantity(?int $maxQuantity)
 */
final class ResourceAccessory extends Entity {
	protected int $accessoryId = 0;
	protected int $resourceId = 0;
	protected ?int $minQuantity = null;
	protected ?int $maxQuantity = null;

	public function __construct() {
		$this->addType('accessoryId', Types::INTEGER);
		$this->addType('resourceId', Types::INTEGER);
		$this->addType('minQuantity', Types::INTEGER);
		$this->addType('maxQuantity', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		$this->markFieldUpdated('accessoryId');
		$this->markFieldUpdated('resourceId');
	}
}
