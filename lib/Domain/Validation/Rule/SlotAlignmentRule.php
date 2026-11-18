<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation\Rule;

use DateTimeImmutable;
use OCA\Interspace\Domain\Recurrence\Occurrence;
use OCA\Interspace\Domain\Schedule\GeneratedSlot;
use OCA\Interspace\Domain\Schedule\SlotGenerator;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ReservationRule;
use OCA\Interspace\Domain\Validation\ResourceConstraints;
use OCA\Interspace\Domain\Validation\RuleViolation;

/**
 * An occurrence must cover a contiguous run of bookable slots of the resource's schedule,
 * starting at the start of a slot and ending at the end of a slot.
 */
final class SlotAlignmentRule implements ReservationRule {
	public const CODE_NOT_ALIGNED = 'not_aligned_to_slots';
	public const CODE_NOT_BOOKABLE = 'slot_not_bookable';
	private const DATE_FORMAT = 'Y-m-d';

	public function __construct(
		private readonly SlotGenerator $generator = new SlotGenerator(),
	) {
	}

	#[\Override]
	public function check(ReservationRequest $request): array {
		$violations = [];
		foreach ($request->resources as $resource) {
			foreach ($request->occurrences as $occurrence) {
				$code = $this->checkOccurrence($resource, $occurrence);
				if ($code !== null) {
					$message = $code === self::CODE_NOT_BOOKABLE
						? "{$resource->name} cannot be booked during this time"
						: "The reservation must start and end at slot boundaries of {$resource->name}";
					$violations[] = new RuleViolation($code, $message, $resource->id, $occurrence->start);
					break;
				}
			}
		}
		return $violations;
	}

	private function checkOccurrence(ResourceConstraints $resource, Occurrence $occurrence): ?string {
		$start = $occurrence->start->getTimestamp();
		$end = $occurrence->end->getTimestamp();
		$expected = $start;
		$bookable = true;
		foreach ($this->slotsCovering($resource, $occurrence->start, $occurrence->end) as $slot) {
			$slotStart = $slot->start->getTimestamp();
			if ($slotStart < $expected) {
				continue;
			}
			if ($slotStart !== $expected) {
				return self::CODE_NOT_ALIGNED;
			}
			$bookable = $bookable && $slot->bookable;
			$expected = $slot->end->getTimestamp();
			if ($expected === $end) {
				return $bookable ? null : self::CODE_NOT_BOOKABLE;
			}
			if ($expected > $end) {
				return self::CODE_NOT_ALIGNED;
			}
		}
		return self::CODE_NOT_ALIGNED;
	}

	/**
	 * @return list<GeneratedSlot>
	 */
	private function slotsCovering(ResourceConstraints $resource, DateTimeImmutable $start, DateTimeImmutable $end): array {
		$firstDay = $start->setTimezone($resource->timeZone)->setTime(0, 0);
		$lastDay = $end->setTimezone($resource->timeZone)->setTime(0, 0);
		$days = min((int)$firstDay->diff($lastDay)->days + 1, SlotGenerator::MAX_DAYS);
		return $this->generator->generate($resource->layout, $resource->timeZone, $firstDay->format(self::DATE_FORMAT), $days);
	}
}
