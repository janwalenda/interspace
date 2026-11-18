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
 * Node in the hierarchical tree of resource groups.
 *
 * @method string getName()
 * @method void setName(string $name)
 * @method ?int getParentId()
 * @method void setParentId(?int $parentId)
 */
final class ResourceGroup extends Entity {
	protected string $name = '';
	protected ?int $parentId = null;

	public function __construct() {
		$this->addType('name', Types::STRING);
		$this->addType('parentId', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('name');
	}
}
