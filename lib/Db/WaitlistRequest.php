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
 * A user waits for a booked time of a resource to become free (UTC Unix timestamps).
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getResourceId()
 * @method void setResourceId(int $resourceId)
 * @method int getStartsAt()
 * @method void setStartsAt(int $startsAt)
 * @method int getEndsAt()
 * @method void setEndsAt(int $endsAt)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
final class WaitlistRequest extends Entity {
	protected string $userId = '';
	protected int $resourceId = 0;
	protected int $startsAt = 0;
	protected int $endsAt = 0;
	protected int $createdAt = 0;

	public function __construct() {
		$this->addType('userId', Types::STRING);
		$this->addType('resourceId', Types::INTEGER);
		$this->addType('startsAt', Types::INTEGER);
		$this->addType('endsAt', Types::INTEGER);
		$this->addType('createdAt', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('userId');
		$this->markFieldUpdated('resourceId');
		$this->markFieldUpdated('startsAt');
		$this->markFieldUpdated('endsAt');
		$this->markFieldUpdated('createdAt');
	}
}
