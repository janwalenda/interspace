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
 * One occurrence of a blackout for one resource.
 *
 * @method int getBlackoutId()
 * @method void setBlackoutId(int $blackoutId)
 * @method int getResourceId()
 * @method void setResourceId(int $resourceId)
 * @method int getStartsAt()
 * @method void setStartsAt(int $startsAt)
 * @method int getEndsAt()
 * @method void setEndsAt(int $endsAt)
 */
final class BlackoutTime extends Entity {
	protected int $blackoutId = 0;
	protected int $resourceId = 0;
	protected int $startsAt = 0;
	protected int $endsAt = 0;

	public function __construct() {
		$this->addType('blackoutId', Types::INTEGER);
		$this->addType('resourceId', Types::INTEGER);
		$this->addType('startsAt', Types::INTEGER);
		$this->addType('endsAt', Types::INTEGER);
		foreach (['blackoutId', 'resourceId', 'startsAt', 'endsAt'] as $field) {
			$this->markFieldUpdated($field);
		}
	}
}
