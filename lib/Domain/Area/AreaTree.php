<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Area;

/**
 * The parent links of all areas, with the checks that keep the tree a tree.
 *
 * Roots have the depth 1. Parent links to unknown areas are treated as roots, and a corrupt loop
 * in stored data ends a path instead of running forever.
 */
final readonly class AreaTree {
	public const MAX_DEPTH = 6;

	/** @var array<int, list<int>> */
	private array $children;

	/**
	 * @param array<int, ?int> $parents parent id of every area, null for roots
	 */
	public function __construct(
		private array $parents,
	) {
		$children = [];
		foreach ($parents as $id => $parentId) {
			if ($parentId !== null && array_key_exists($parentId, $parents)) {
				$children[$parentId][] = $id;
			}
		}
		$this->children = $children;
	}

	public function has(int $id): bool {
		return array_key_exists($id, $this->parents);
	}

	/**
	 * @return list<int> all area ids
	 */
	public function ids(): array {
		return array_keys($this->parents);
	}

	/**
	 * The area and its ancestors, starting with the area itself.
	 *
	 * @return list<int> empty for unknown areas
	 */
	public function path(int $id): array {
		$path = [];
		$seen = [];
		$current = $this->has($id) ? $id : null;
		while ($current !== null && !isset($seen[$current])) {
			$path[] = $current;
			$seen[$current] = true;
			$parent = $this->parents[$current] ?? null;
			$current = $parent !== null && $this->has($parent) ? $parent : null;
		}
		return $path;
	}

	/**
	 * Whether the area is the given ancestor or lies below it.
	 */
	public function isWithin(int $id, int $ancestorId): bool {
		return in_array($ancestorId, $this->path($id), true);
	}

	/**
	 * The area and everything below it.
	 *
	 * @return list<int> empty for unknown areas
	 */
	public function subtree(int $id): array {
		if (!$this->has($id)) {
			return [];
		}
		$result = [];
		$queue = [$id];
		$seen = [];
		while ($queue !== []) {
			$current = array_shift($queue);
			if (isset($seen[$current])) {
				continue;
			}
			$seen[$current] = true;
			$result[] = $current;
			foreach ($this->children[$current] ?? [] as $child) {
				$queue[] = $child;
			}
		}
		return $result;
	}

	/**
	 * Levels of the subtree of an area, 1 for an area without sub-areas.
	 */
	public function height(int $id): int {
		$height = 0;
		foreach ($this->subtree($id) as $member) {
			$height = max($height, count($this->path($member)) - count($this->path($id)) + 1);
		}
		return $height;
	}

	/**
	 * Check that a new area can be created below the parent.
	 *
	 * @throws InvalidAreaTreeException
	 */
	public function checkNewChild(?int $parentId): void {
		if ($parentId === null) {
			return;
		}
		if (!$this->has($parentId)) {
			throw InvalidAreaTreeException::unknownParent($parentId);
		}
		if (count($this->path($parentId)) + 1 > self::MAX_DEPTH) {
			throw InvalidAreaTreeException::tooDeep(self::MAX_DEPTH);
		}
	}

	/**
	 * Check that an area with its subtree can be moved below a new parent.
	 *
	 * @throws InvalidAreaTreeException
	 */
	public function checkMove(int $id, ?int $parentId): void {
		if ($parentId === null) {
			if ($this->height($id) > self::MAX_DEPTH) {
				throw InvalidAreaTreeException::tooDeep(self::MAX_DEPTH);
			}
			return;
		}
		if (!$this->has($parentId)) {
			throw InvalidAreaTreeException::unknownParent($parentId);
		}
		if ($this->isWithin($parentId, $id)) {
			throw InvalidAreaTreeException::cycle();
		}
		if (count($this->path($parentId)) + $this->height($id) > self::MAX_DEPTH) {
			throw InvalidAreaTreeException::tooDeep(self::MAX_DEPTH);
		}
	}
}
