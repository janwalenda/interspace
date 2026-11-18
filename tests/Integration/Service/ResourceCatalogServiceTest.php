<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Service;

use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\ResourceCatalogService;
use OCA\Interspace\Tests\Integration\DatabaseTestCase;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ResourceCatalogService::class)]
final class ResourceCatalogServiceTest extends DatabaseTestCase {
	private ResourceCatalogService $catalog;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->catalog = Server::get(ResourceCatalogService::class);
	}

	public function testTypeLifecycle(): void {
		$type = $this->catalog->createType(' Room ', ' Meeting rooms ');
		self::assertSame('Room', $type->getName());
		self::assertSame('Meeting rooms', $type->getDescription());

		$updated = $this->catalog->updateType($type->getId(), 'Meeting room', null);
		self::assertSame('Meeting room', $updated->getName());
		self::assertNull($updated->getDescription());
		self::assertContains($type->getId(), array_map(static fn ($t): int => $t->getId(), $this->catalog->types()));

		$this->catalog->deleteType($type->getId());
		$this->expectException(NotFoundException::class);
		$this->catalog->updateType($type->getId(), 'Gone', null);
	}

	public function testTypeNameIsRequired(): void {
		$this->expectException(ValidationException::class);
		$this->catalog->createType('   ', null);
	}

	public function testTypesInUseCannotBeDeleted(): void {
		$type = $this->catalog->createType('Vehicle', null);
		$resource = $this->fixtures->resource($this->fixtures->schedule(), 'Van');
		$resource->setTypeId($type->getId());
		Server::get(BookableResourceMapper::class)->update($resource);

		$this->expectException(ConflictException::class);
		$this->catalog->deleteType($type->getId());
	}

	public function testGroupTreeAndDeletionRules(): void {
		$building = $this->catalog->createGroup('Building', null);
		$floor = $this->catalog->createGroup('Floor 1', $building->getId());
		self::assertSame($building->getId(), $floor->getParentId());

		$conflict = null;
		try {
			$this->catalog->deleteGroup($building->getId());
		} catch (ConflictException $e) {
			$conflict = $e;
		}
		self::assertInstanceOf(ConflictException::class, $conflict, 'A group with subgroups was deleted');

		$moved = $this->catalog->updateGroup($floor->getId(), 'Floor 1', null);
		self::assertNull($moved->getParentId());
		$this->catalog->deleteGroup($building->getId());
		self::assertNotContains($building->getId(), array_map(static fn ($g): int => $g->getId(), $this->catalog->groups()));
	}

	public function testGroupsWithResourcesCannotBeDeleted(): void {
		$group = $this->catalog->createGroup('Lab', null);
		$resource = $this->fixtures->resource($this->fixtures->schedule(), 'Microscope');
		$resource->setGroupId($group->getId());
		Server::get(BookableResourceMapper::class)->update($resource);

		$this->expectException(ConflictException::class);
		$this->catalog->deleteGroup($group->getId());
	}

	public function testGroupCyclesAndUnknownParentsAreRejected(): void {
		$root = $this->catalog->createGroup('Root', null);
		$child = $this->catalog->createGroup('Child', $root->getId());
		$grandchild = $this->catalog->createGroup('Grandchild', $child->getId());

		self::assertSame([ResourceCatalogService::CODE_CYCLE], $this->errorCodes(fn () => $this->catalog->updateGroup($root->getId(), 'Root', $grandchild->getId())));
		self::assertSame([ResourceCatalogService::CODE_CYCLE], $this->errorCodes(fn () => $this->catalog->updateGroup($root->getId(), 'Root', $root->getId())));
		self::assertSame([ResourceCatalogService::CODE_UNKNOWN_PARENT], $this->errorCodes(fn () => $this->catalog->createGroup('Orphan', PHP_INT_MAX)));
	}

	public function testUnknownGroupsAreNotFound(): void {
		$this->expectException(NotFoundException::class);
		$this->catalog->deleteGroup(PHP_INT_MAX);
	}

	/**
	 * @param callable(): mixed $call
	 * @return list<string>
	 */
	private function errorCodes(callable $call): array {
		try {
			$call();
		} catch (ValidationException $e) {
			return array_map(static fn (ValidationError $error): string => $error->code, $e->errors);
		}
		self::fail('Expected a ValidationException');
	}
}
