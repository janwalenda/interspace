<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Access of a Nextcloud user or group to a resource.
 *
 * @method int getResourceId()
 * @method void setResourceId(int $resourceId)
 * @method int getPrincipalType()
 * @method void setPrincipalType(int $principalType)
 * @method string getPrincipalId()
 * @method void setPrincipalId(string $principalId)
 * @method int getLevel()
 * @method void setLevel(int $level)
 */
final class Permission extends Entity {
	protected int $resourceId = 0;
	protected int $principalType = PrincipalType::User->value;
	protected string $principalId = '';
	protected int $level = PermissionLevel::View->value;

	public function __construct() {
		$this->addType('resourceId', Types::INTEGER);
		$this->addType('principalType', Types::INTEGER);
		$this->addType('principalId', Types::STRING);
		$this->addType('level', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('resourceId');
		$this->markFieldUpdated('principalType');
		$this->markFieldUpdated('principalId');
		$this->markFieldUpdated('level');
	}

	public function getPrincipalTypeEnum(): PrincipalType {
		return PrincipalType::from($this->getPrincipalType());
	}

	public function setPrincipalTypeEnum(PrincipalType $value): void {
		$this->setPrincipalType($value->value);
	}
	public function getPermissionLevel(): PermissionLevel {
		return PermissionLevel::from($this->getLevel());
	}

	public function setPermissionLevel(PermissionLevel $value): void {
		$this->setLevel($value->value);
	}
}
