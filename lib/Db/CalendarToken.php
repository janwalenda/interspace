<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\CalendarTokenScope;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Secret token granting read access to an iCalendar feed.
 *
 * @method string getToken()
 * @method void setToken(string $token)
 * @method string getOwnerUid()
 * @method void setOwnerUid(string $ownerUid)
 * @method int getScope()
 * @method void setScope(int $scope)
 * @method ?int getScopeId()
 * @method void setScopeId(?int $scopeId)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
final class CalendarToken extends Entity {
	protected string $token = '';
	protected string $ownerUid = '';
	protected int $scope = CalendarTokenScope::User->value;
	protected ?int $scopeId = null;
	protected int $createdAt = 0;

	public function __construct() {
		$this->addType('token', Types::STRING);
		$this->addType('ownerUid', Types::STRING);
		$this->addType('scope', Types::INTEGER);
		$this->addType('scopeId', Types::INTEGER);
		$this->addType('createdAt', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('token');
		$this->markFieldUpdated('ownerUid');
		$this->markFieldUpdated('scope');
		$this->markFieldUpdated('createdAt');
	}

	public function getCalendarTokenScope(): CalendarTokenScope {
		return CalendarTokenScope::from($this->getScope());
	}

	public function setCalendarTokenScope(CalendarTokenScope $value): void {
		$this->setScope($value->value);
	}
}
