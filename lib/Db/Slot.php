<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A time slot of a schedule; minutes are counted from local midnight in the schedule time zone.
 *
 * @method int getScheduleId()
 * @method void setScheduleId(int $scheduleId)
 * @method ?int getWeekday()
 * @method void setWeekday(?int $weekday)
 * @method int getStartMinute()
 * @method void setStartMinute(int $startMinute)
 * @method int getEndMinute()
 * @method void setEndMinute(int $endMinute)
 * @method bool getBookable()
 * @method void setBookable(bool $bookable)
 * @method ?string getLabel()
 * @method void setLabel(?string $label)
 */
final class Slot extends Entity {
	protected int $scheduleId = 0;
	protected ?int $weekday = null;
	protected int $startMinute = 0;
	protected int $endMinute = 0;
	protected bool $bookable = true;
	protected ?string $label = null;

	public function __construct() {
		$this->addType('scheduleId', Types::INTEGER);
		$this->addType('weekday', Types::INTEGER);
		$this->addType('startMinute', Types::INTEGER);
		$this->addType('endMinute', Types::INTEGER);
		$this->addType('bookable', Types::BOOLEAN);
		$this->addType('label', Types::STRING);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('scheduleId');
		$this->markFieldUpdated('startMinute');
		$this->markFieldUpdated('endMinute');
		$this->markFieldUpdated('bookable');
	}

	public function getIsoWeekday(): ?IsoWeekday {
		$value = $this->getWeekday();
		return $value === null ? null : IsoWeekday::from($value);
	}

	public function setIsoWeekday(?IsoWeekday $value): void {
		$this->setWeekday($value?->value);
	}
}
