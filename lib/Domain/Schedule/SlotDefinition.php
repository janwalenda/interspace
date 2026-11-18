<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Schedule;

use OCA\Interspace\Domain\Enum\IsoWeekday;

/**
 * A slot of a schedule layout; minutes are counted from local midnight, the end is exclusive.
 */
final readonly class SlotDefinition {
	public const MINUTES_PER_DAY = 1440;
	public const MAX_LABEL_LENGTH = 255;

	/**
	 * @param IsoWeekday|null $weekday null applies the slot to every day without own slots
	 * @throws InvalidSlotLayoutException
	 */
	public function __construct(
		public ?IsoWeekday $weekday,
		public int $startMinute,
		public int $endMinute,
		public bool $bookable = true,
		public ?string $label = null,
	) {
		if ($startMinute < 0 || $endMinute > self::MINUTES_PER_DAY || $startMinute >= $endMinute) {
			throw new InvalidSlotLayoutException('A slot must start before it ends, within one day (0-1440 minutes)');
		}
		if ($label !== null && mb_strlen($label) > self::MAX_LABEL_LENGTH) {
			throw new InvalidSlotLayoutException('A slot label may have at most ' . self::MAX_LABEL_LENGTH . ' characters');
		}
	}

	public function overlaps(self $other): bool {
		return $this->startMinute < $other->endMinute && $other->startMinute < $this->endMinute;
	}
}
