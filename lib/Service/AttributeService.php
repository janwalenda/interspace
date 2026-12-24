<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\Attribute;
use OCA\Interspace\Db\AttributeMapper;
use OCA\Interspace\Db\AttributeValue;
use OCA\Interspace\Db\AttributeValueMapper;
use OCA\Interspace\Domain\Attribute\AttributeDefinition;
use OCA\Interspace\Domain\Attribute\AttributeError;
use OCA\Interspace\Domain\Attribute\AttributeValidator;
use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCA\Interspace\Domain\Enum\AttributeType;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\AttributeInput;
use OCA\Interspace\Service\Input\InputReader;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\TTransactional;
use OCP\IDBConnection;

/**
 * Custom attributes of reservations, resources and resource types, and their values.
 *
 * Values travel as maps from attribute ID to value: text for text, multiline, select and date
 * attributes, a boolean for checkboxes. Admin-only values are hidden from and kept for everybody
 * who does not administer the entity.
 */
final class AttributeService {
	use TTransactional;

	public const FIELD = 'attributes';
	public const CODE_DUPLICATE = 'duplicate';
	public const CODE_IMMUTABLE = 'immutable';

	private readonly AttributeValidator $validator;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly AttributeMapper $attributes,
		private readonly AttributeValueMapper $values,
		private readonly IDBConnection $db,
	) {
		$this->validator = new AttributeValidator();
	}

	/**
	 * @return list<Attribute> ordered by entity, sort order and label
	 */
	public function list(): array {
		return $this->attributes->findAll();
	}

	public function create(AttributeInput $input): Attribute {
		return $this->attributes->insert($this->apply(new Attribute(), $input));
	}

	/**
	 * The kind of entity cannot change, since stored values belong to it.
	 *
	 * @throws NotFoundException
	 * @throws ValidationException if the entity changes
	 */
	public function update(int $id, AttributeInput $input): Attribute {
		$attribute = $this->find($id);
		if ($attribute->getAttributeEntity() !== $input->entity) {
			throw ValidationException::single('entity', self::CODE_IMMUTABLE, 'The kind of entity of an attribute cannot change');
		}
		return $this->attributes->update($this->apply($attribute, $input));
	}

	/**
	 * Delete an attribute together with its values.
	 *
	 * @throws NotFoundException
	 */
	public function delete(int $id): void {
		$attribute = $this->find($id);
		$this->atomic(function () use ($attribute): void {
			$this->values->deleteByAttribute($attribute->getId());
			$this->attributes->delete($attribute);
		}, $this->db);
	}

	/**
	 * Stored values of entities, keyed by entity ID and attribute ID.
	 *
	 * @param list<int> $entityIds
	 * @return array<int, array<int, string>>
	 */
	public function valuesOf(AttributeEntity $entity, array $entityIds): array {
		$result = [];
		foreach ($this->values->findFor($this->idsOf($entity), $entityIds) as $value) {
			$result[$value->getEntityId()][$value->getAttributeId()] = $value->getValue();
		}
		return $result;
	}

	/**
	 * Validate submitted values. Admin-only values of non-administrators are taken from $stored.
	 *
	 * @param array<array-key, mixed>|null $input submitted values as a list of {attributeId, value};
	 *                                            null keeps the stored ones without checking them
	 * @param array<int, string> $stored current values of the entity
	 * @return array<int, string> the values to store
	 * @throws ValidationException with fields "attributes.{index}.{key}" for malformed entries and
	 *                             "attributes.{id}" for invalid values
	 */
	public function validate(AttributeEntity $entity, ?array $input, bool $isAdmin, array $stored = []): array {
		if ($input === null) {
			return $stored;
		}
		$attributes = $this->attributes->findByEntity($entity);
		$check = $this->validator->check(array_map(static fn (Attribute $a): AttributeDefinition => $a->definition(), $attributes), $this->keyed($input), $isAdmin);
		$errors = $check->errors;
		if ($errors !== []) {
			throw new ValidationException(array_map(
				static fn (AttributeError $e): ValidationError => new ValidationError(self::FIELD . ".{$e->attributeId}", $e->code, $e->message),
				$errors,
			));
		}
		$values = $check->values;
		if (!$isAdmin) {
			foreach ($attributes as $attribute) {
				if ($attribute->getAdminOnly() && isset($stored[$attribute->getId()])) {
					$values[$attribute->getId()] = $stored[$attribute->getId()];
				}
			}
			ksort($values);
		}
		return $values;
	}

	/**
	 * Replace the stored values of an entity.
	 *
	 * @param array<int, string> $values validated values keyed by attribute ID
	 */
	public function store(AttributeEntity $entity, int $entityId, array $values): void {
		$this->values->deleteFor($this->idsOf($entity), $entityId);
		foreach ($values as $attributeId => $text) {
			$value = new AttributeValue();
			$value->setAttributeId($attributeId);
			$value->setEntityId($entityId);
			$value->setValue($text);
			$this->values->insert($value);
		}
	}

	public function forget(AttributeEntity $entity, int $entityId): void {
		$this->values->deleteFor($this->idsOf($entity), $entityId);
	}

	/**
	 * Values in their API form, in attribute order, without admin-only ones for non-administrators.
	 *
	 * @param array<int, string> $values stored values keyed by attribute ID
	 * @return list<array{attributeId: int, value: string|bool}>
	 */
	public function present(AttributeEntity $entity, array $values, bool $isAdmin): array {
		$result = [];
		foreach ($this->attributes->findByEntity($entity) as $attribute) {
			$value = $values[$attribute->getId()] ?? null;
			if ($value === null || ($attribute->getAdminOnly() && !$isAdmin)) {
				continue;
			}
			$result[] = [
				'attributeId' => $attribute->getId(),
				'value' => $attribute->getAttributeType() === AttributeType::Checkbox ? $value === AttributeValidator::CHECKED : $value,
			];
		}
		return $result;
	}

	/**
	 * Submitted values keyed by attribute ID.
	 *
	 * @param array<array-key, mixed> $input list of {attributeId, value}
	 * @return array<array-key, mixed>
	 * @throws ValidationException for malformed entries and attributes listed more than once
	 */
	private function keyed(array $input): array {
		$reader = new InputReader([self::FIELD => $input]);
		$seen = [];
		$valid = [];
		foreach ($reader->listOfObjects(self::FIELD) as $index => $item) {
			$entry = new InputReader($item, self::FIELD . ".{$index}.");
			$id = $entry->requiredInt('attributeId', 1, PHP_INT_MAX);
			if (!array_key_exists('value', $item)) {
				$entry->error('value', InputReader::CODE_REQUIRED, 'value is required');
			} elseif (!$entry->hasErrors() && isset($seen[$id])) {
				$entry->error('attributeId', self::CODE_DUPLICATE, "Attribute {$id} is listed more than once");
			}
			$reader->merge($entry);
			if (!$entry->hasErrors()) {
				$seen[$id] = true;
				$valid[] = $item;
			}
		}
		$reader->throwIfInvalid();
		return array_column($valid, 'value', 'attributeId');
	}

	/**
	 * @throws NotFoundException
	 */
	private function find(int $id): Attribute {
		try {
			return $this->attributes->findById($id);
		} catch (DoesNotExistException) {
			throw NotFoundException::entity('Attribute', $id);
		}
	}

	/**
	 * @return list<int>
	 */
	private function idsOf(AttributeEntity $entity): array {
		return array_map(static fn (Attribute $a): int => $a->getId(), $this->attributes->findByEntity($entity));
	}

	private function apply(Attribute $attribute, AttributeInput $input): Attribute {
		$attribute->setAttributeEntity($input->entity);
		$attribute->setAttributeType($input->type);
		$attribute->setLabel($input->label);
		$attribute->setRequired($input->required);
		$attribute->setPattern($input->pattern);
		$attribute->setOptionList($input->options);
		$attribute->setAdminOnly($input->adminOnly);
		$attribute->setSortOrder($input->sortOrder);
		return $attribute;
	}
}
