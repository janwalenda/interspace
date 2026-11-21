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
 * A countable add-on such as a projector, booked together with resources.
 * A null quantity means the accessory is not limited.
 *
 * @method string getName()
 * @method void setName(string $name)
 * @method ?string getDescription()
 * @method void setDescription(?string $description)
 * @method ?int getQuantity()
 * @method void setQuantity(?int $quantity)
 */
final class Accessory extends Entity {
	protected string $name = '';
	protected ?string $description = null;
	protected ?int $quantity = null;

	public function __construct() {
		$this->addType('name', Types::STRING);
		$this->addType('description', Types::STRING);
		$this->addType('quantity', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		$this->markFieldUpdated('name');
	}
}
