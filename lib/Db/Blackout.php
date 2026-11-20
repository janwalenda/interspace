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
 * A (recurring) period in which resources cannot be booked, e.g. maintenance or holidays.
 * Its occurrences per resource are stored as BlackoutTime rows.
 *
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method int getScheduleId()
 * @method void setScheduleId(int $scheduleId)
 * @method int getStartsAt()
 * @method void setStartsAt(int $startsAt)
 * @method int getEndsAt()
 * @method void setEndsAt(int $endsAt)
 * @method ?string getRecurrence()
 * @method void setRecurrence(?string $recurrence)
 * @method string getCreatedBy()
 * @method void setCreatedBy(string $createdBy)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
final class Blackout extends Entity {
	protected string $title = '';
	protected int $scheduleId = 0;
	protected int $startsAt = 0;
	protected int $endsAt = 0;
	protected ?string $recurrence = null;
	protected string $createdBy = '';
	protected int $createdAt = 0;
	protected int $updatedAt = 0;

	public function __construct() {
		$this->addType('title', Types::STRING);
		$this->addType('scheduleId', Types::INTEGER);
		$this->addType('startsAt', Types::INTEGER);
		$this->addType('endsAt', Types::INTEGER);
		$this->addType('recurrence', Types::STRING);
		$this->addType('createdBy', Types::STRING);
		$this->addType('createdAt', Types::INTEGER);
		$this->addType('updatedAt', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		foreach (['title', 'scheduleId', 'startsAt', 'endsAt', 'createdBy', 'createdAt', 'updatedAt'] as $field) {
			$this->markFieldUpdated($field);
		}
	}
}
