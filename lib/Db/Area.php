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
 * A node in the tree of areas, for example a regional office with its local offices.
 *
 * Areas group schedules for delegated administration. They do not decide who may book.
 *
 * @method ?int getParentId()
 * @method void setParentId(?int $parentId)
 * @method string getName()
 * @method void setName(string $name)
 * @method ?string getDescription()
 * @method void setDescription(?string $description)
 * @method int getSortOrder()
 * @method void setSortOrder(int $sortOrder)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
final class Area extends Entity {
	protected ?int $parentId = null;
	protected string $name = '';
	protected ?string $description = null;
	protected int $sortOrder = 0;
	protected int $createdAt = 0;
	protected int $updatedAt = 0;

	public function __construct() {
		$this->addType('parentId', Types::INTEGER);
		$this->addType('name', Types::STRING);
		$this->addType('description', Types::TEXT);
		$this->addType('sortOrder', Types::INTEGER);
		$this->addType('createdAt', Types::INTEGER);
		$this->addType('updatedAt', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		// Entity::fromRow() resets these marks, so loaded entities are unaffected.
		$this->markFieldUpdated('name');
		$this->markFieldUpdated('sortOrder');
		$this->markFieldUpdated('createdAt');
		$this->markFieldUpdated('updatedAt');
	}
}
