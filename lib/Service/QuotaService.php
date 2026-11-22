<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service;

use DateTimeZone;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\Quota;
use OCA\Interspace\Db\QuotaMapper;
use OCA\Interspace\Db\ScheduleMapper;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Validation\QuotaLimit;
use OCA\Interspace\Exception\NotFoundException;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\InputReader;
use OCA\Interspace\Service\Input\QuotaInput;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Quotas limit how many hours or reservations a user may book per day, week, month or year (#24).
 */
final class QuotaService {
	public const CODE_UNKNOWN = 'unknown_reference';

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly QuotaMapper $quotas,
		private readonly BookableResourceMapper $resources,
		private readonly ScheduleMapper $schedules,
		private readonly IGroupManager $groupManager,
		private readonly IUserManager $userManager,
		private readonly ITimeFactory $time,
	) {
	}

	/**
	 * @return list<Quota>
	 */
	public function list(): array {
		return $this->quotas->findAll();
	}

	/**
	 * @throws ValidationException
	 */
	public function create(QuotaInput $input): Quota {
		$this->validateReferences($input);
		$quota = new Quota();
		$quota->setCreatedAt($this->time->getTime());
		return $this->quotas->insert($this->apply($quota, $input));
	}

	/**
	 * @throws NotFoundException
	 * @throws ValidationException
	 */
	public function update(int $id, QuotaInput $input): Quota {
		$quota = $this->find($id);
		$this->validateReferences($input);
		return $this->quotas->update($this->apply($quota, $input));
	}

	/**
	 * @throws NotFoundException
	 */
	public function delete(int $id): void {
		$this->quotas->delete($this->find($id));
	}

	/**
	 * @throws NotFoundException
	 */
	public function find(int $id): Quota {
		try {
			return $this->quotas->findById($id);
		} catch (DoesNotExistException) {
			throw NotFoundException::entity('Quota', $id);
		}
	}

	/**
	 * Quotas that apply to an owner booking resources of one schedule.
	 *
	 * @param non-empty-list<BookableResource> $resources
	 * @return list<QuotaLimit>
	 */
	public function limitsFor(string $ownerUid, array $resources): array {
		$quotas = $this->quotas->findAll();
		if ($quotas === []) {
			return [];
		}
		$owner = $this->userManager->get($ownerUid);
		$groups = $owner === null ? [] : $this->groupManager->getUserGroupIds($owner);
		$scheduleId = $resources[0]->getScheduleId();
		$schedule = $this->schedules->findById($scheduleId);
		$timeZone = new DateTimeZone($schedule->timeZoneName());
		$weekStart = IsoWeekday::from($schedule->getWeekStart());
		$bookedIds = array_map(static fn (BookableResource $r): int => $r->getId(), $resources);
		// A schedule quota counts the bookings of every resource of the schedule.
		$scheduleResourceIds = array_map(static fn (BookableResource $r): int => $r->getId(), $this->resources->findBySchedule($scheduleId));

		$limits = [];
		foreach ($quotas as $quota) {
			$groupId = $quota->getGroupId();
			if ($groupId !== null && !in_array($groupId, $groups, true)) {
				continue;
			}
			$quotaResourceId = $quota->getResourceId();
			$resourceIds = match (true) {
				$quotaResourceId !== null => [$quotaResourceId],
				$quota->getScheduleId() !== null => $quota->getScheduleId() === $scheduleId ? $scheduleResourceIds : null,
				default => [],
			};
			if ($resourceIds === null || ($resourceIds !== [] && array_intersect($resourceIds, $bookedIds) === [])) {
				continue;
			}
			$amount = max(1, $quota->getAmount());
			$limits[] = new QuotaLimit($quota->getId(), $quota->getQuotaUnit(), $amount, $quota->getQuotaPeriod(), $resourceIds, $timeZone, $weekStart);
		}
		return $limits;
	}

	private function apply(Quota $quota, QuotaInput $input): Quota {
		$quota->setUnit($input->unit->value);
		$quota->setAmount($input->amount);
		$quota->setPeriod($input->period->value);
		$quota->setGroupId($input->groupId);
		$quota->setScheduleId($input->scheduleId);
		$quota->setResourceId($input->resourceId);
		$quota->setUpdatedAt($this->time->getTime());
		return $quota;
	}

	/**
	 * @throws ValidationException
	 */
	private function validateReferences(QuotaInput $input): void {
		$errors = new InputReader([]);
		if ($input->groupId !== null && !$this->groupManager->groupExists($input->groupId)) {
			$errors->error('groupId', self::CODE_UNKNOWN, "Group {$input->groupId} does not exist");
		}
		if ($input->resourceId !== null && $this->resources->findByIds([$input->resourceId]) === []) {
			$errors->error('resourceId', self::CODE_UNKNOWN, "Resource {$input->resourceId} does not exist");
		}
		if ($input->scheduleId !== null) {
			try {
				$this->schedules->findById($input->scheduleId);
			} catch (DoesNotExistException) {
				$errors->error('scheduleId', self::CODE_UNKNOWN, "Schedule {$input->scheduleId} does not exist");
			}
		}
		$errors->throwIfInvalid();
	}
}
