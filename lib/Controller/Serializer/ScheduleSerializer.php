<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller\Serializer;

use DateTimeInterface;
use OCA\Interspace\Db\Schedule;
use OCA\Interspace\Domain\Schedule\GeneratedSlot;
use OCA\Interspace\Domain\Schedule\SlotDefinition;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use OCA\Interspace\ResponseDefinitions;

/**
 * Converts schedules and slots into their API representation.
 *
 * @psalm-import-type InterspaceSchedule from ResponseDefinitions
 * @psalm-import-type InterspaceScheduleDetails from ResponseDefinitions
 * @psalm-import-type InterspaceSlot from ResponseDefinitions
 * @psalm-import-type InterspaceGeneratedSlot from ResponseDefinitions
 */
final class ScheduleSerializer {
	/**
	 * @return InterspaceSchedule
	 */
	public function schedule(Schedule $schedule): array {
		return [
			'id' => $schedule->getId(),
			'areaId' => $schedule->getAreaId(),
			'name' => $schedule->getName(),
			'description' => $schedule->getDescription(),
			'timezone' => $schedule->getTimezone(),
			'weekStart' => $schedule->getWeekStart(),
			'daysVisible' => $schedule->getDaysVisible(),
		];
	}

	/**
	 * @return InterspaceScheduleDetails
	 */
	public function details(Schedule $schedule, SlotLayout $layout): array {
		return $this->schedule($schedule) + [
			'slots' => array_map($this->slot(...), $layout->slots),
		];
	}

	/**
	 * @return InterspaceSlot
	 */
	public function slot(SlotDefinition $slot): array {
		return [
			'weekday' => $slot->weekday?->value,
			'startMinute' => $slot->startMinute,
			'endMinute' => $slot->endMinute,
			'bookable' => $slot->bookable,
			'label' => $slot->label,
		];
	}

	/**
	 * Times are ISO 8601 with the schedule's UTC offset, e.g. 2026-11-20T09:00:00+01:00.
	 *
	 * @return InterspaceGeneratedSlot
	 */
	public function generatedSlot(GeneratedSlot $slot): array {
		return [
			'start' => $slot->start->format(DateTimeInterface::ATOM),
			'end' => $slot->end->format(DateTimeInterface::ATOM),
			'bookable' => $slot->bookable,
			'label' => $slot->label,
		];
	}
}
