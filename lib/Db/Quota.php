<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\QuotaPeriod;
use OCA\Interspace\Domain\Enum\QuotaUnit;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Limits the hours or reservations a user may book per period. It applies to everybody or to one
 * Nextcloud group, and to all resources, one schedule or one resource.
 *
 * @method int getUnit()
 * @method void setUnit(int $unit)
 * @method int getAmount()
 * @method void setAmount(int $amount)
 * @method int getPeriod()
 * @method void setPeriod(int $period)
 * @method ?string getGroupId()
 * @method void setGroupId(?string $groupId)
 * @method ?int getScheduleId()
 * @method void setScheduleId(?int $scheduleId)
 * @method ?int getResourceId()
 * @method void setResourceId(?int $resourceId)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
final class Quota extends Entity {
	protected int $unit = QuotaUnit::Hours->value;
	protected int $amount = 1;
	protected int $period = QuotaPeriod::Week->value;
	protected ?string $groupId = null;
	protected ?int $scheduleId = null;
	protected ?int $resourceId = null;
	protected int $createdAt = 0;
	protected int $updatedAt = 0;

	public function __construct() {
		$this->addType('unit', Types::INTEGER);
		$this->addType('amount', Types::INTEGER);
		$this->addType('period', Types::INTEGER);
		$this->addType('groupId', Types::STRING);
		$this->addType('scheduleId', Types::INTEGER);
		$this->addType('resourceId', Types::INTEGER);
		$this->addType('createdAt', Types::INTEGER);
		$this->addType('updatedAt', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		foreach (['unit', 'amount', 'period', 'createdAt', 'updatedAt'] as $field) {
			$this->markFieldUpdated($field);
		}
	}

	public function getQuotaUnit(): QuotaUnit {
		return QuotaUnit::from($this->getUnit());
	}

	public function getQuotaPeriod(): QuotaPeriod {
		return QuotaPeriod::from($this->getPeriod());
	}
}
