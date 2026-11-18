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
 * Link between a reservation series and a booked resource.
 *
 * @method int getSeriesId()
 * @method void setSeriesId(int $seriesId)
 * @method int getResourceId()
 * @method void setResourceId(int $resourceId)
 */
final class SeriesResource extends Entity {
	protected int $seriesId = 0;
	protected int $resourceId = 0;

	public function __construct() {
		$this->addType('seriesId', Types::INTEGER);
		$this->addType('resourceId', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('seriesId');
		$this->markFieldUpdated('resourceId');
	}
}
