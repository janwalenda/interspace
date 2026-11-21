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
 * Quantity of an accessory booked by every occurrence of a reservation series.
 *
 * @method int getSeriesId()
 * @method void setSeriesId(int $seriesId)
 * @method int getAccessoryId()
 * @method void setAccessoryId(int $accessoryId)
 * @method int getQuantity()
 * @method void setQuantity(int $quantity)
 */
final class SeriesAccessory extends Entity {
	protected int $seriesId = 0;
	protected int $accessoryId = 0;
	protected int $quantity = 0;

	public function __construct() {
		$this->addType('seriesId', Types::INTEGER);
		$this->addType('accessoryId', Types::INTEGER);
		$this->addType('quantity', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		foreach (['seriesId', 'accessoryId', 'quantity'] as $field) {
			$this->markFieldUpdated($field);
		}
	}
}
