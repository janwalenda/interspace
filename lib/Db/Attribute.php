<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCA\Interspace\Domain\Attribute\AttributeDefinition;
use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCA\Interspace\Domain\Enum\AttributeType;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A custom field of reservations, resources or resource types. Select options are stored as a
 * JSON list.
 *
 * @method int getEntity()
 * @method void setEntity(int $entity)
 * @method int getType()
 * @method void setType(int $type)
 * @method string getLabel()
 * @method void setLabel(string $label)
 * @method bool getRequired()
 * @method void setRequired(bool $required)
 * @method ?string getPattern()
 * @method void setPattern(?string $pattern)
 * @method ?string getOptions()
 * @method void setOptions(?string $options)
 * @method bool getAdminOnly()
 * @method void setAdminOnly(bool $adminOnly)
 * @method int getSortOrder()
 * @method void setSortOrder(int $sortOrder)
 */
final class Attribute extends Entity {
	protected int $entity = 0;
	protected int $type = 0;
	protected string $label = '';
	protected bool $required = false;
	protected ?string $pattern = null;
	protected ?string $options = null;
	protected bool $adminOnly = false;
	protected int $sortOrder = 0;

	public function __construct() {
		$this->addType('entity', Types::INTEGER);
		$this->addType('type', Types::INTEGER);
		$this->addType('label', Types::STRING);
		$this->addType('required', Types::BOOLEAN);
		$this->addType('pattern', Types::STRING);
		$this->addType('options', Types::STRING);
		$this->addType('adminOnly', Types::BOOLEAN);
		$this->addType('sortOrder', Types::INTEGER);
		// Setters only mark changed values; persist defaults of NOT NULL columns on insert as well.
		foreach (['entity', 'type', 'label', 'required', 'adminOnly', 'sortOrder'] as $field) {
			$this->markFieldUpdated($field);
		}
	}

	public function getAttributeEntity(): AttributeEntity {
		return AttributeEntity::from($this->getEntity());
	}

	public function setAttributeEntity(AttributeEntity $entity): void {
		$this->setEntity($entity->value);
	}

	public function getAttributeType(): AttributeType {
		return AttributeType::from($this->getType());
	}

	public function setAttributeType(AttributeType $type): void {
		$this->setType($type->value);
	}

	/**
	 * @return list<string>
	 */
	public function getOptionList(): array {
		$options = $this->getOptions();
		if ($options === null) {
			return [];
		}
		/** @var array<array-key, mixed>|null $decoded written by setOptionList() */
		$decoded = json_decode($options, true);
		return is_array($decoded) ? array_values(array_filter($decoded, is_string(...))) : [];
	}

	/**
	 * @param list<string> $options
	 */
	public function setOptionList(array $options): void {
		$this->setOptions($options === [] ? null : json_encode($options, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
	}

	public function definition(): AttributeDefinition {
		return new AttributeDefinition(
			$this->getId(),
			$this->getLabel(),
			$this->getAttributeType(),
			$this->getRequired(),
			$this->getPattern(),
			$this->getOptionList(),
			$this->getAdminOnly(),
		);
	}
}
