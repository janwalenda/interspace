<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A bookable resource with its booking rules. Durations and notice periods are minutes.
 *
 * @method int getScheduleId()
 * @method void setScheduleId(int $scheduleId)
 * @method ?int getTypeId()
 * @method void setTypeId(?int $typeId)
 * @method ?int getGroupId()
 * @method void setGroupId(?int $groupId)
 * @method string getName()
 * @method void setName(string $name)
 * @method ?string getDescription()
 * @method void setDescription(?string $description)
 * @method ?string getLocation()
 * @method void setLocation(?string $location)
 * @method int getStatus()
 * @method void setStatus(int $status)
 * @method ?string getStatusReason()
 * @method void setStatusReason(?string $statusReason)
 * @method ?int getMinDuration()
 * @method void setMinDuration(?int $minDuration)
 * @method ?int getMaxDuration()
 * @method void setMaxDuration(?int $maxDuration)
 * @method ?int getMinNotice()
 * @method void setMinNotice(?int $minNotice)
 * @method ?int getMaxNotice()
 * @method void setMaxNotice(?int $maxNotice)
 * @method ?int getBufferTime()
 * @method void setBufferTime(?int $bufferTime)
 * @method ?int getMaxParticipants()
 * @method void setMaxParticipants(?int $maxParticipants)
 * @method bool getAllowMultiDay()
 * @method void setAllowMultiDay(bool $allowMultiDay)
 * @method bool getRequiresApproval()
 * @method void setRequiresApproval(bool $requiresApproval)
 * @method bool getRequiresCheckIn()
 * @method void setRequiresCheckIn(bool $requiresCheckIn)
 * @method ?int getAutoReleaseAfter()
 * @method void setAutoReleaseAfter(?int $autoReleaseAfter)
 * @method ?string getColor()
 * @method void setColor(?string $color)
 * @method ?int getSortOrder()
 * @method void setSortOrder(?int $sortOrder)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
final class BookableResource extends Entity {
	protected int $scheduleId = 0;
	protected ?int $typeId = null;
	protected ?int $groupId = null;
	protected string $name = '';
	protected ?string $description = null;
	protected ?string $location = null;
	protected int $status = ResourceStatus::Available->value;
	protected ?string $statusReason = null;
	protected ?int $minDuration = null;
	protected ?int $maxDuration = null;
	protected ?int $minNotice = null;
	protected ?int $maxNotice = null;
	protected ?int $bufferTime = null;
	protected ?int $maxParticipants = null;
	protected bool $allowMultiDay = false;
	protected bool $requiresApproval = false;
	protected bool $requiresCheckIn = false;
	/** minutes after the start to release a reservation nobody checked in to; null to keep it */
	protected ?int $autoReleaseAfter = null;
	protected ?string $color = null;
	protected ?int $sortOrder = null;
	protected int $createdAt = 0;
	protected int $updatedAt = 0;

	public function __construct() {
		$this->addType('scheduleId', Types::INTEGER);
		$this->addType('typeId', Types::INTEGER);
		$this->addType('groupId', Types::INTEGER);
		$this->addType('name', Types::STRING);
		$this->addType('description', Types::TEXT);
		$this->addType('location', Types::STRING);
		$this->addType('status', Types::INTEGER);
		$this->addType('statusReason', Types::STRING);
		$this->addType('minDuration', Types::INTEGER);
		$this->addType('maxDuration', Types::INTEGER);
		$this->addType('minNotice', Types::INTEGER);
		$this->addType('maxNotice', Types::INTEGER);
		$this->addType('bufferTime', Types::INTEGER);
		$this->addType('maxParticipants', Types::INTEGER);
		$this->addType('allowMultiDay', Types::BOOLEAN);
		$this->addType('requiresApproval', Types::BOOLEAN);
		$this->addType('requiresCheckIn', Types::BOOLEAN);
		$this->addType('autoReleaseAfter', Types::INTEGER);
		$this->addType('color', Types::STRING);
		$this->addType('sortOrder', Types::INTEGER);
		$this->addType('createdAt', Types::INTEGER);
		$this->addType('updatedAt', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('scheduleId');
		$this->markFieldUpdated('name');
		$this->markFieldUpdated('status');
		$this->markFieldUpdated('allowMultiDay');
		$this->markFieldUpdated('requiresApproval');
		$this->markFieldUpdated('requiresCheckIn');
		$this->markFieldUpdated('createdAt');
		$this->markFieldUpdated('updatedAt');
	}

	public function getResourceStatus(): ResourceStatus {
		return ResourceStatus::from($this->getStatus());
	}

	public function setResourceStatus(ResourceStatus $value): void {
		$this->setStatus($value->value);
	}
}
