<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use DateTimeZone;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\QuotaMapper;
use OCA\Interspace\Db\Schedule;
use OCA\Interspace\Db\ScheduleMapper;
use OCA\Interspace\Db\Slot;
use OCA\Interspace\Db\SlotMapper;
use OCA\Interspace\Domain\Schedule\GeneratedSlot;
use OCA\Interspace\Domain\Schedule\InvalidSlotLayoutException;
use OCA\Interspace\Domain\Schedule\SlotDefinition;
use OCA\Interspace\Domain\Schedule\SlotGenerator;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use OCA\Interspace\Exception\ConflictException;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\InputReader;
use OCA\Interspace\Service\Input\ScheduleInput;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;

/**
 * Manages schedules and their slot layouts.
 */
final class ScheduleService {
	use TTransactional;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly QuotaMapper $quotas,
		private readonly ScheduleMapper $schedules,
		private readonly SlotMapper $slots,
		private readonly BookableResourceMapper $resources,
		private readonly SlotGenerator $generator,
		private readonly ITimeFactory $time,
		private readonly IDBConnection $db,
	) {
	}

	/**
	 * @return list<Schedule>
	 */
	public function findAll(): array {
		return $this->schedules->findAll();
	}

	/**
	 * @throws NotFoundException
	 */
	public function find(int $id): Schedule {
		try {
			return $this->schedules->findById($id);
		} catch (DoesNotExistException) {
			throw NotFoundException::entity('Schedule', $id);
		}
	}

	/**
	 * @throws NotFoundException
	 */
	public function layout(int $scheduleId): SlotLayout {
		$this->find($scheduleId);
		return $this->loadLayout($scheduleId);
	}

	private function loadLayout(int $scheduleId): SlotLayout {
		return SlotLayout::fromSlots(array_map(
			static fn (Slot $slot): SlotDefinition => new SlotDefinition(
				$slot->getIsoWeekday(),
				$slot->getStartMinute(),
				$slot->getEndMinute(),
				$slot->getBookable(),
				$slot->getLabel(),
			),
			$this->slots->findBySchedule($scheduleId),
		));
	}

	public function create(ScheduleInput $input): Schedule {
		return $this->atomic(function () use ($input): Schedule {
			$schedule = new Schedule();
			$schedule->setCreatedAt($this->time->getTime());
			$schedule = $this->schedules->insert($this->apply($schedule, $input));
			$this->replaceSlots($schedule->getId(), $input->layout);
			return $schedule;
		}, $this->db);
	}

	/**
	 * @throws NotFoundException
	 */
	public function update(int $id, ScheduleInput $input): Schedule {
		$schedule = $this->find($id);
		return $this->atomic(function () use ($schedule, $input): Schedule {
			$schedule = $this->schedules->update($this->apply($schedule, $input));
			$this->replaceSlots($schedule->getId(), $input->layout);
			return $schedule;
		}, $this->db);
	}

	/**
	 * @throws NotFoundException
	 * @throws ConflictException if resources still belong to the schedule
	 */
	public function delete(int $id): void {
		$schedule = $this->find($id);
		if ($this->resources->findBySchedule($id) !== []) {
			throw new ConflictException('The schedule still has resources; move or delete them first');
		}
		$this->atomic(function () use ($schedule): void {
			$this->slots->deleteBySchedule($schedule->getId());
			$this->quotas->deleteBySchedule($schedule->getId());
			$this->schedules->delete($schedule);
		}, $this->db);
	}

	/**
	 * Concrete slots of a schedule for consecutive days, in the schedule time zone.
	 *
	 * @return list<GeneratedSlot>
	 * @throws NotFoundException
	 * @throws ValidationException for an invalid date or day count
	 */
	public function generateSlots(int $scheduleId, string $firstDay, int $days): array {
		$schedule = $this->find($scheduleId);
		try {
			return $this->generator->generate($this->loadLayout($scheduleId), new DateTimeZone($schedule->timeZoneName()), $firstDay, $days);
		} catch (InvalidSlotLayoutException $e) {
			throw ValidationException::single('from', InputReader::CODE_INVALID, $e->getMessage());
		}
	}

	private function apply(Schedule $schedule, ScheduleInput $input): Schedule {
		$schedule->setName($input->name);
		$schedule->setDescription($input->description);
		$schedule->setTimezone($input->timezone);
		$schedule->setWeekStart($input->weekStart->value);
		$schedule->setDaysVisible($input->daysVisible);
		$schedule->setUpdatedAt($this->time->getTime());
		return $schedule;
	}

	private function replaceSlots(int $scheduleId, SlotLayout $layout): void {
		$this->slots->deleteBySchedule($scheduleId);
		foreach ($layout->slots as $definition) {
			$slot = new Slot();
			$slot->setScheduleId($scheduleId);
			$slot->setIsoWeekday($definition->weekday);
			$slot->setStartMinute($definition->startMinute);
			$slot->setEndMinute($definition->endMinute);
			$slot->setBookable($definition->bookable);
			$slot->setLabel($definition->label);
			$this->slots->insert($slot);
		}
	}
}
