<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A reservation series: owner, title, status and optional recurrence (JSON).
 *
 * @method string getReference()
 * @method void setReference(string $reference)
 * @method string getOwnerUid()
 * @method void setOwnerUid(string $ownerUid)
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method ?string getDescription()
 * @method void setDescription(?string $description)
 * @method int getStatus()
 * @method void setStatus(int $status)
 * @method ?string getRecurrence()
 * @method void setRecurrence(?string $recurrence)
 * @method ?int getReminderStart()
 * @method void setReminderStart(?int $reminderStart)
 * @method ?int getReminderEnd()
 * @method void setReminderEnd(?int $reminderEnd)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
final class ReservationSeries extends Entity {
	protected string $reference = '';
	protected string $ownerUid = '';
	protected string $title = '';
	protected ?string $description = null;
	protected int $status = ReservationStatus::Pending->value;
	protected ?string $recurrence = null;
	/** minutes before the start to remind; null for no reminder */
	protected ?int $reminderStart = null;
	/** minutes before the end to remind; null for no reminder */
	protected ?int $reminderEnd = null;
	protected int $createdAt = 0;
	protected int $updatedAt = 0;

	public function __construct() {
		$this->addType('reference', Types::STRING);
		$this->addType('ownerUid', Types::STRING);
		$this->addType('title', Types::STRING);
		$this->addType('description', Types::TEXT);
		$this->addType('status', Types::INTEGER);
		$this->addType('recurrence', Types::TEXT);
		$this->addType('reminderStart', Types::INTEGER);
		$this->addType('reminderEnd', Types::INTEGER);
		$this->addType('createdAt', Types::INTEGER);
		$this->addType('updatedAt', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('reference');
		$this->markFieldUpdated('ownerUid');
		$this->markFieldUpdated('title');
		$this->markFieldUpdated('status');
		$this->markFieldUpdated('createdAt');
		$this->markFieldUpdated('updatedAt');
	}

	public function getReservationStatus(): ReservationStatus {
		return ReservationStatus::from($this->getStatus());
	}

	public function setReservationStatus(ReservationStatus $value): void {
		$this->setStatus($value->value);
	}
}
