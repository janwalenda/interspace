<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Enum\AdminScope;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A Nextcloud group administering the app, a schedule or a resource.
 *
 * @method int getScope()
 * @method void setScope(int $scope)
 * @method ?int getScopeId()
 * @method void setScopeId(?int $scopeId)
 * @method string getGroupId()
 * @method void setGroupId(string $groupId)
 */
final class AdminAssignment extends Entity {
	protected int $scope = AdminScope::App->value;
	protected ?int $scopeId = null;
	protected string $groupId = '';

	public function __construct() {
		$this->addType('scope', Types::INTEGER);
		$this->addType('scopeId', Types::INTEGER);
		$this->addType('groupId', Types::STRING);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('scope');
		$this->markFieldUpdated('groupId');
	}

	public function getAdminScope(): AdminScope {
		return AdminScope::from($this->getScope());
	}

	public function setAdminScope(AdminScope $value): void {
		$this->setScope($value->value);
	}
}
