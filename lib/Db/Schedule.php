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
 * A schedule groups resources and defines time zone and slot layout. It belongs to at most one area.
 *
 * @method string getName()
 * @method void setName(string $name)
 * @method ?int getAreaId()
 * @method void setAreaId(?int $areaId)
 * @method ?string getDescription()
 * @method void setDescription(?string $description)
 * @method string getTimezone()
 * @method void setTimezone(string $timezone)
 * @method int getWeekStart()
 * @method void setWeekStart(int $weekStart)
 * @method int getDaysVisible()
 * @method void setDaysVisible(int $daysVisible)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
final class Schedule extends Entity {
	public const DEFAULT_DAYS_VISIBLE = 7;
	public const DEFAULT_TIMEZONE = 'UTC';

	protected string $name = '';
	protected ?int $areaId = null;
	protected ?string $description = null;
	protected string $timezone = self::DEFAULT_TIMEZONE;
	protected int $weekStart = IsoWeekday::Monday->value;
	protected int $daysVisible = self::DEFAULT_DAYS_VISIBLE;
	protected int $createdAt = 0;
	protected int $updatedAt = 0;

	public function __construct() {
		$this->addType('name', Types::STRING);
		$this->addType('areaId', Types::INTEGER);
		$this->addType('description', Types::TEXT);
		$this->addType('timezone', Types::STRING);
		$this->addType('weekStart', Types::INTEGER);
		$this->addType('daysVisible', Types::INTEGER);
		$this->addType('createdAt', Types::INTEGER);
		$this->addType('updatedAt', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('name');
		$this->markFieldUpdated('timezone');
		$this->markFieldUpdated('weekStart');
		$this->markFieldUpdated('daysVisible');
		$this->markFieldUpdated('createdAt');
		$this->markFieldUpdated('updatedAt');
	}

	/**
	 * @return non-empty-string
	 */
	public function timeZoneName(): string {
		$timezone = $this->getTimezone();
		return $timezone === '' ? self::DEFAULT_TIMEZONE : $timezone;
	}
}
