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
 * Connects a Calendar app event that invites an Interspace room with the reservation series made
 * for it. One link per event and room.
 *
 * @method string getEventUid()
 * @method void setEventUid(string $eventUid)
 * @method int getResourceId()
 * @method void setResourceId(int $resourceId)
 * @method int getSeriesId()
 * @method void setSeriesId(int $seriesId)
 * @method string getOrganizerUid()
 * @method void setOrganizerUid(string $organizerUid)
 * @method string getOrganizerAddress()
 * @method void setOrganizerAddress(string $organizerAddress)
 * @method string getRoomAddress()
 * @method void setRoomAddress(string $roomAddress)
 * @method int getSequence()
 * @method void setSequence(int $sequence)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
final class CalendarLink extends Entity {
	protected string $eventUid = '';
	protected int $resourceId = 0;
	protected int $seriesId = 0;
	protected string $organizerUid = '';
	protected string $organizerAddress = '';
	protected string $roomAddress = '';
	protected int $sequence = 0;
	protected int $createdAt = 0;

	public function __construct() {
		$this->addType('eventUid', Types::STRING);
		$this->addType('resourceId', Types::INTEGER);
		$this->addType('seriesId', Types::INTEGER);
		$this->addType('organizerUid', Types::STRING);
		$this->addType('organizerAddress', Types::STRING);
		$this->addType('roomAddress', Types::STRING);
		$this->addType('sequence', Types::INTEGER);
		$this->addType('createdAt', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		foreach (['eventUid', 'resourceId', 'seriesId', 'organizerUid', 'organizerAddress', 'roomAddress', 'sequence', 'createdAt'] as $field) {
			$this->markFieldUpdated($field);
		}
	}
}
