<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\ParticipantRole;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A participant, invitee or guest of a reservation series.
 *
 * @method int getSeriesId()
 * @method void setSeriesId(int $seriesId)
 * @method int getRole()
 * @method void setRole(int $role)
 * @method ?string getUserId()
 * @method void setUserId(?string $userId)
 * @method ?string getEmail()
 * @method void setEmail(?string $email)
 * @method ?string getDisplayName()
 * @method void setDisplayName(?string $displayName)
 */
final class Participant extends Entity {
	protected int $seriesId = 0;
	protected int $role = ParticipantRole::Participant->value;
	protected ?string $userId = null;
	protected ?string $email = null;
	protected ?string $displayName = null;

	public function __construct() {
		$this->addType('seriesId', Types::INTEGER);
		$this->addType('role', Types::INTEGER);
		$this->addType('userId', Types::STRING);
		$this->addType('email', Types::STRING);
		$this->addType('displayName', Types::STRING);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('seriesId');
		$this->markFieldUpdated('role');
	}

	public function getParticipantRole(): ParticipantRole {
		return ParticipantRole::from($this->getRole());
	}

	public function setParticipantRole(ParticipantRole $value): void {
		$this->setRole($value->value);
	}
}
