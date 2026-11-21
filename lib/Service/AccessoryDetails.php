<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\Accessory;
use OCA\Interspace\Db\ResourceAccessory;

/**
 * An accessory with the resources it is bound to.
 */
final readonly class AccessoryDetails {
	/**
	 * @param list<ResourceAccessory> $resources ordered by resource; empty means every resource
	 */
	public function __construct(
		public Accessory $accessory,
		public array $resources,
	) {
	}
}
