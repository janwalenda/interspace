<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Schedule;

use OCA\Interspace\Domain\Enum\IsoWeekday;

/**
 * The slots of a schedule.
 *
 * Slots without weekday apply to every day. A weekday with own slots uses only those, which
 * allows e.g. shorter opening hours on Saturdays. Slots of the same day must not overlap.
 */
final readonly class SlotLayout {
	/**
	 * @param list<SlotDefinition> $slots
	 */
	private function __construct(
		public array $slots,
	) {
	}

	/**
	 * @param list<SlotDefinition> $slots
	 * @throws InvalidSlotLayoutException if two slots of the same day overlap
	 */
	public static function fromSlots(array $slots): self {
		usort($slots, static fn (SlotDefinition $a, SlotDefinition $b): int
			=> [$a->weekday?->value ?? 0, $a->startMinute] <=> [$b->weekday?->value ?? 0, $b->startMinute]);
		$layout = new self($slots);
		foreach (IsoWeekday::cases() as $weekday) {
			$daySlots = $layout->slotsFor($weekday);
			for ($i = 1, $count = count($daySlots); $i < $count; $i++) {
				if ($daySlots[$i - 1]->overlaps($daySlots[$i])) {
					throw new InvalidSlotLayoutException("Slots on {$weekday->name} overlap");
				}
			}
		}
		return $layout;
	}

	/**
	 * Slots that apply on the given weekday, ordered by start time.
	 *
	 * @return list<SlotDefinition>
	 */
	public function slotsFor(IsoWeekday $weekday): array {
		$specific = array_values(array_filter($this->slots, static fn (SlotDefinition $slot): bool => $slot->weekday === $weekday));
		if ($specific !== []) {
			return $specific;
		}
		return array_values(array_filter($this->slots, static fn (SlotDefinition $slot): bool => $slot->weekday === null));
	}
}
