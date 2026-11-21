<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use OCA\Interspace\Db\Accessory;
use OCA\Interspace\Db\AccessoryMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\ResourceAccessory;
use OCA\Interspace\Db\ResourceAccessoryMapper;
use OCA\Interspace\Db\SeriesAccessoryMapper;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\AccessoryInput;
use OCA\Interspace\Service\Input\AccessoryQuantity;
use OCA\Interspace\Service\Input\AccessoryResourceInput;
use OCA\Interspace\Service\Input\InputReader;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\TTransactional;
use OCP\IDBConnection;

/**
 * Accessories: countable add-ons such as projectors, optionally bound to resources.
 */
final class AccessoryService {
	use TTransactional;

	public const CODE_UNKNOWN_RESOURCE = 'unknown_resource';

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly AccessoryMapper $accessories,
		private readonly ResourceAccessoryMapper $bindings,
		private readonly SeriesAccessoryMapper $seriesAccessories,
		private readonly BookableResourceMapper $resources,
		private readonly IDBConnection $db,
	) {
	}

	/**
	 * @return list<AccessoryDetails> ordered by name
	 */
	public function list(): array {
		$byAccessory = [];
		foreach ($this->bindings->findAll() as $binding) {
			$byAccessory[$binding->getAccessoryId()][] = $binding;
		}
		return array_map(
			static fn (Accessory $a): AccessoryDetails => new AccessoryDetails($a, $byAccessory[$a->getId()] ?? []),
			$this->accessories->findAll(),
		);
	}

	/**
	 * The given quantities, raised to the minimum the resource requires of its bound accessories.
	 *
	 * @param list<AccessoryQuantity> $quantities
	 * @return list<AccessoryQuantity> ordered by accessory
	 */
	public function withRequired(int $resourceId, array $quantities): array {
		$result = [];
		foreach ($quantities as $quantity) {
			$result[$quantity->accessoryId] = $quantity->quantity;
		}
		foreach ($this->bindings->findByResources([$resourceId]) as $binding) {
			$min = $binding->getMinQuantity() ?? 0;
			if (($result[$binding->getAccessoryId()] ?? 0) < $min) {
				$result[$binding->getAccessoryId()] = $min;
			}
		}
		ksort($result);
		$list = [];
		foreach ($result as $accessoryId => $quantity) {
			$list[] = new AccessoryQuantity($accessoryId, $quantity);
		}
		return $list;
	}

	/**
	 * @throws ValidationException
	 */
	public function create(AccessoryInput $input): AccessoryDetails {
		$this->validateResources($input);
		return $this->atomic(function () use ($input): AccessoryDetails {
			$accessory = $this->accessories->insert($this->apply(new Accessory(), $input));
			return new AccessoryDetails($accessory, $this->writeBindings($accessory->getId(), $input));
		}, $this->db);
	}

	/**
	 * @throws NotFoundException
	 * @throws ValidationException
	 */
	public function update(int $id, AccessoryInput $input): AccessoryDetails {
		$accessory = $this->find($id);
		$this->validateResources($input);
		return $this->atomic(function () use ($accessory, $input): AccessoryDetails {
			$accessory = $this->accessories->update($this->apply($accessory, $input));
			$this->bindings->deleteByAccessory($accessory->getId());
			return new AccessoryDetails($accessory, $this->writeBindings($accessory->getId(), $input));
		}, $this->db);
	}

	/**
	 * Delete an accessory; reservations that booked it keep their resources.
	 *
	 * @throws NotFoundException
	 */
	public function delete(int $id): void {
		$accessory = $this->find($id);
		$this->atomic(function () use ($accessory): void {
			$this->bindings->deleteByAccessory($accessory->getId());
			$this->seriesAccessories->deleteByAccessory($accessory->getId());
			$this->accessories->delete($accessory);
		}, $this->db);
	}

	/**
	 * @throws NotFoundException
	 */
	private function find(int $id): Accessory {
		try {
			return $this->accessories->findById($id);
		} catch (DoesNotExistException) {
			throw NotFoundException::entity('Accessory', $id);
		}
	}

	private function apply(Accessory $accessory, AccessoryInput $input): Accessory {
		$accessory->setName($input->name);
		$accessory->setDescription($input->description);
		$accessory->setQuantity($input->quantity);
		return $accessory;
	}

	/**
	 * @return list<ResourceAccessory>
	 */
	private function writeBindings(int $accessoryId, AccessoryInput $input): array {
		$written = [];
		foreach ($input->resources as $resource) {
			$binding = new ResourceAccessory();
			$binding->setAccessoryId($accessoryId);
			$binding->setResourceId($resource->resourceId);
			$binding->setMinQuantity($resource->minQuantity);
			$binding->setMaxQuantity($resource->maxQuantity);
			$written[] = $this->bindings->insert($binding);
		}
		usort($written, static fn (ResourceAccessory $a, ResourceAccessory $b): int => $a->getResourceId() <=> $b->getResourceId());
		return $written;
	}

	/**
	 * @throws ValidationException for unknown resources
	 */
	private function validateResources(AccessoryInput $input): void {
		$ids = array_map(static fn (AccessoryResourceInput $r): int => $r->resourceId, $input->resources);
		$known = array_flip(array_map(static fn (BookableResource $r): int => $r->getId(), $this->resources->findByIds($ids)));
		$errors = new InputReader([]);
		foreach ($ids as $index => $id) {
			if (!isset($known[$id])) {
				$errors->error("resources.{$index}.resourceId", self::CODE_UNKNOWN_RESOURCE, "Resource {$id} does not exist");
			}
		}
		$errors->throwIfInvalid();
	}
}
