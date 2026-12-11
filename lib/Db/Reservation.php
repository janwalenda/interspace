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
 * One concrete occurrence of a reservation series (UTC Unix timestamps, end exclusive).
 *
 * @method int getSeriesId()
 * @method void setSeriesId(int $seriesId)
 * @method int getStartsAt()
 * @method void setStartsAt(int $startsAt)
 * @method int getEndsAt()
 * @method void setEndsAt(int $endsAt)
 * @method ?int getCheckedInAt()
 * @method void setCheckedInAt(?int $checkedInAt)
 * @method ?int getCheckedOutAt()
 * @method void setCheckedOutAt(?int $checkedOutAt)
 */
final class Reservation extends Entity {
	protected int $seriesId = 0;
	protected int $startsAt = 0;
	protected int $endsAt = 0;
	protected ?int $checkedInAt = null;
	protected ?int $checkedOutAt = null;

	public function __construct() {
		$this->addType('seriesId', Types::INTEGER);
		$this->addType('startsAt', Types::INTEGER);
		$this->addType('endsAt', Types::INTEGER);
		$this->addType('checkedInAt', Types::INTEGER);
		$this->addType('checkedOutAt', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('seriesId');
		$this->markFieldUpdated('startsAt');
		$this->markFieldUpdated('endsAt');
	}
}
