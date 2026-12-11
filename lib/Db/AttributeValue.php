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
 * The value of a custom attribute for one reservation series, resource or resource type.
 *
 * @method int getAttributeId()
 * @method void setAttributeId(int $attributeId)
 * @method int getEntityId()
 * @method void setEntityId(int $entityId)
 * @method string getValue()
 * @method void setValue(string $value)
 */
final class AttributeValue extends Entity {
	protected int $attributeId = 0;
	protected int $entityId = 0;
	protected string $value = '';

	public function __construct() {
		$this->addType('attributeId', Types::INTEGER);
		$this->addType('entityId', Types::INTEGER);
		$this->addType('value', Types::STRING);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		foreach (['attributeId', 'entityId', 'value'] as $field) {
			$this->markFieldUpdated($field);
		}
	}
}
