<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A Nextcloud user or group administering the app, an area, a schedule or a resource.
 *
 * @method int getScope()
 * @method void setScope(int $scope)
 * @method ?int getScopeId()
 * @method void setScopeId(?int $scopeId)
 * @method int getPrincipalType()
 * @method void setPrincipalType(int $principalType)
 * @method string getPrincipalId()
 * @method void setPrincipalId(string $principalId)
 */
final class AdminAssignment extends Entity {
	protected int $scope = AdminScope::App->value;
	protected ?int $scopeId = null;
	protected int $principalType = PrincipalType::Group->value;
	protected string $principalId = '';

	public function __construct() {
		$this->addType('scope', Types::INTEGER);
		$this->addType('scopeId', Types::INTEGER);
		$this->addType('principalType', Types::INTEGER);
		$this->addType('principalId', Types::STRING);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('scope');
		$this->markFieldUpdated('principalType');
		$this->markFieldUpdated('principalId');
	}

	public function getAdminScope(): AdminScope {
		return AdminScope::from($this->getScope());
	}

	public function setAdminScope(AdminScope $value): void {
		$this->setScope($value->value);
	}

	public function getPrincipalTypeEnum(): PrincipalType {
		return PrincipalType::from($this->getPrincipalType());
	}

	public function setPrincipalTypeEnum(PrincipalType $value): void {
		$this->setPrincipalType($value->value);
	}
}
