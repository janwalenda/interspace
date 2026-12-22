<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Area;

use OCA\Interspace\Domain\Area\AreaTree;
use OCA\Interspace\Domain\Area\InvalidAreaTreeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AreaTree::class)]
#[CoversClass(InvalidAreaTreeException::class)]
final class AreaTreeTest extends TestCase {
	/**
	 * State office (1) with the offices of members of parliament (2) and districts (3);
	 * district 4 lies below 3, and 5 is a second top-level area.
	 */
	private static function tree(): AreaTree {
		return new AreaTree([1 => null, 2 => 1, 3 => 1, 4 => 3, 5 => null]);
	}

	public function testPathsAndSubtrees(): void {
		$tree = self::tree();

		self::assertSame([4, 3, 1], $tree->path(4));
		self::assertSame([1], $tree->path(1));
		self::assertSame([], $tree->path(99));
		self::assertSame([1, 2, 3, 4], $tree->subtree(1));
		self::assertSame([3, 4], $tree->subtree(3));
		self::assertSame([], $tree->subtree(99));
		self::assertSame([1, 2, 3, 4, 5], $tree->ids());
		self::assertTrue($tree->has(5));
		self::assertFalse($tree->has(6));
	}

	public function testIsWithinFollowsTheParentsOnly(): void {
		$tree = self::tree();

		self::assertTrue($tree->isWithin(4, 1));
		self::assertTrue($tree->isWithin(4, 4));
		self::assertFalse($tree->isWithin(4, 2), 'a sibling area is not a parent');
		self::assertFalse($tree->isWithin(1, 4), 'a parent does not lie below its child');
		self::assertFalse($tree->isWithin(4, 5));
	}

	public function testHeightCountsTheLevelsBelow(): void {
		$tree = self::tree();

		self::assertSame(3, $tree->height(1));
		self::assertSame(2, $tree->height(3));
		self::assertSame(1, $tree->height(4));
		self::assertSame(0, $tree->height(99));
	}

	public function testUnknownParentsAndLoopsInStoredDataDoNotBreakThePath(): void {
		$tree = new AreaTree([1 => 42, 2 => 3, 3 => 2]);

		self::assertSame([1], $tree->path(1), 'a link to an unknown area makes a root');
		self::assertSame([2, 3], $tree->path(2));
		self::assertSame([2, 3], $tree->subtree(2));
	}

	public function testNewChildrenNeedAnExistingParentAndRespectTheDepth(): void {
		$tree = self::chain(AreaTree::MAX_DEPTH);

		$tree->checkNewChild(null);
		$tree->checkNewChild(AreaTree::MAX_DEPTH - 1);
		self::assertReason(InvalidAreaTreeException::TOO_DEEP, static fn () => $tree->checkNewChild(AreaTree::MAX_DEPTH));
		self::assertReason(InvalidAreaTreeException::UNKNOWN_PARENT, static fn () => $tree->checkNewChild(99));
	}

	public function testMovesRejectCyclesUnknownParentsAndTooDeepTrees(): void {
		$tree = self::tree();

		$tree->checkMove(3, 2);
		$tree->checkMove(3, null);
		self::assertReason(InvalidAreaTreeException::CYCLE, static fn () => $tree->checkMove(1, 4));
		self::assertReason(InvalidAreaTreeException::CYCLE, static fn () => $tree->checkMove(3, 3));
		self::assertReason(InvalidAreaTreeException::UNKNOWN_PARENT, static fn () => $tree->checkMove(3, 99));

		// Moving a subtree counts all of its levels.
		$deep = self::chain(AreaTree::MAX_DEPTH - 1);
		$withBranch = new AreaTree(self::parents(AreaTree::MAX_DEPTH - 1) + [100 => null, 101 => 100]);
		$deep->checkMove(AreaTree::MAX_DEPTH - 1, null);
		self::assertReason(InvalidAreaTreeException::TOO_DEEP, static fn () => $withBranch->checkMove(100, AreaTree::MAX_DEPTH - 1));
		$withBranch->checkMove(100, AreaTree::MAX_DEPTH - 2);
	}

	/**
	 * Areas 1 → 2 → … → n, each below the previous one.
	 */
	private static function chain(int $levels): AreaTree {
		return new AreaTree(self::parents($levels));
	}

	/**
	 * @return array<int, ?int>
	 */
	private static function parents(int $levels): array {
		$parents = [];
		for ($id = 1; $id <= $levels; $id++) {
			$parents[$id] = $id === 1 ? null : $id - 1;
		}
		return $parents;
	}

	/**
	 * @param callable(): void $change
	 */
	private static function assertReason(string $reason, callable $change): void {
		try {
			$change();
			self::fail("Expected {$reason}");
		} catch (InvalidAreaTreeException $e) {
			self::assertSame($reason, $e->reason);
		}
	}
}
