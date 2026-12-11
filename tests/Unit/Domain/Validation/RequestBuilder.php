<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Validation;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Enum\QuotaPeriod;
use OCA\Interspace\Domain\Enum\QuotaUnit;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Domain\Recurrence\Occurrence;
use OCA\Interspace\Domain\Schedule\SlotDefinition;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use OCA\Interspace\Domain\Validation\AccessoryBinding;
use OCA\Interspace\Domain\Validation\ExistingAccessoryBooking;
use OCA\Interspace\Domain\Validation\ExistingBlackout;
use OCA\Interspace\Domain\Validation\ExistingBooking;
use OCA\Interspace\Domain\Validation\OwnerBooking;
use OCA\Interspace\Domain\Validation\QuotaLimit;
use OCA\Interspace\Domain\Validation\RequestedAccessory;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ResourceConstraints;

/**
 * Builds reservation requests for rule tests. Times are local Europe/Berlin wall-clock times.
 */
final class RequestBuilder {
	public const RESOURCE_ID = 1;
	public const ACCESSORY_ID = 7;
	public const NOW = '2026-11-20 08:00';
	private const TZ = 'Europe/Berlin';
	private const QUARTER_HOUR = 15;

	/** @var list<Occurrence> */
	private array $occurrences = [];
	/** @var array{minDuration?: int, maxDuration?: int, minNotice?: int, maxNotice?: int, bufferTime?: int, maxParticipants?: int, allowMultiDay?: bool} */
	private array $rules = [];
	/** @var list<ExistingBooking> */
	private array $bookings = [];
	/** @var list<ExistingBlackout> */
	private array $blackouts = [];
	/** @var list<RequestedAccessory> */
	private array $accessories = [];
	/** @var list<ExistingAccessoryBooking> */
	private array $accessoryBookings = [];
	/** @var list<QuotaLimit> */
	private array $quotas = [];
	/** @var list<OwnerBooking> */
	private array $ownerBookings = [];
	/** @var list<array{int, string}> */
	private array $extraResources = [];
	private ?SlotLayout $layout = null;
	private ResourceStatus $status = ResourceStatus::Available;
	private bool $permitted = true;
	private int $participants = 0;

	public static function at(string $start, string $end): self {
		return (new self())->occurrence($start, $end);
	}

	public function occurrence(string $start, string $end): self {
		$this->occurrences[] = new Occurrence(self::time($start), self::time($end));
		return $this;
	}

	/**
	 * @param array{minDuration?: int, maxDuration?: int, minNotice?: int, maxNotice?: int, bufferTime?: int, maxParticipants?: int, allowMultiDay?: bool} $rules
	 */
	public function rules(array $rules): self {
		$this->rules = $rules;
		return $this;
	}

	public function status(ResourceStatus $status): self {
		$this->status = $status;
		return $this;
	}

	public function withoutPermission(): self {
		$this->permitted = false;
		return $this;
	}

	public function participants(int $count): self {
		$this->participants = $count;
		return $this;
	}

	public function booked(string $start, string $end, int $resourceId = self::RESOURCE_ID): self {
		$this->bookings[] = new ExistingBooking($resourceId, self::time($start)->getTimestamp(), self::time($end)->getTimestamp());
		return $this;
	}

	public function blackout(string $start, string $end, string $title = 'Maintenance', int $resourceId = self::RESOURCE_ID): self {
		$this->blackouts[] = new ExistingBlackout($resourceId, self::time($start)->getTimestamp(), self::time($end)->getTimestamp(), $title);
		return $this;
	}

	/**
	 * Request an accessory (quantity 0: not requested, but known to the rules).
	 *
	 * @param list<AccessoryBinding> $bindings
	 */
	public function accessory(int $quantity, ?int $available = null, array $bindings = [], int $id = self::ACCESSORY_ID, string $name = 'Projector'): self {
		$this->accessories[] = new RequestedAccessory($id, $name, $quantity, $available, $bindings);
		return $this;
	}

	/**
	 * @param positive-int $amount
	 * @param list<int> $resourceIds resources whose bookings count; empty for all
	 */
	public function quota(QuotaUnit $unit, int $amount, QuotaPeriod $period, array $resourceIds = [], IsoWeekday $weekStart = IsoWeekday::Monday): self {
		$this->quotas[] = new QuotaLimit(count($this->quotas) + 1, $unit, $amount, $period, $resourceIds, new DateTimeZone(self::TZ), $weekStart);
		return $this;
	}

	/**
	 * @param list<int> $resourceIds
	 */
	public function ownBooking(string $start, string $end, array $resourceIds = [self::RESOURCE_ID]): self {
		$this->ownerBookings[] = new OwnerBooking(self::time($start)->getTimestamp(), self::time($end)->getTimestamp(), $resourceIds);
		return $this;
	}

	public function accessoryBooked(string $start, string $end, int $quantity, int $accessoryId = self::ACCESSORY_ID): self {
		$this->accessoryBookings[] = new ExistingAccessoryBooking($accessoryId, self::time($start)->getTimestamp(), self::time($end)->getTimestamp(), $quantity);
		return $this;
	}

	/**
	 * Book a further resource with the same rules.
	 */
	public function alsoResource(int $id, string $name): self {
		$this->extraResources[] = [$id, $name];
		return $this;
	}

	public function layout(SlotLayout $layout): self {
		$this->layout = $layout;
		return $this;
	}

	public function build(): ReservationRequest {
		$rules = $this->rules;
		$resource = new ResourceConstraints(
			id: self::RESOURCE_ID,
			name: 'Room A',
			status: $this->status,
			layout: $this->layout ?? self::quarterHourSlots(),
			timeZone: new DateTimeZone(self::TZ),
			minDuration: $rules['minDuration'] ?? null,
			maxDuration: $rules['maxDuration'] ?? null,
			minNotice: $rules['minNotice'] ?? null,
			maxNotice: $rules['maxNotice'] ?? null,
			bufferTime: $rules['bufferTime'] ?? null,
			maxParticipants: $rules['maxParticipants'] ?? null,
			allowMultiDay: $rules['allowMultiDay'] ?? false,
		);
		$resources = [$resource];
		foreach ($this->extraResources as [$id, $name]) {
			$resources[] = new ResourceConstraints($id, $name, $resource->status, $resource->layout, $resource->timeZone);
		}
		$occurrences = $this->occurrences;
		assert($occurrences !== []);
		return new ReservationRequest(
			occurrences: $occurrences,
			resources: $resources,
			now: self::time(self::NOW),
			bookableResourceIds: $this->permitted ? [self::RESOURCE_ID] : [],
			existingBookings: $this->bookings,
			participantCount: $this->participants,
			blackouts: $this->blackouts,
			accessories: $this->accessories,
			accessoryBookings: $this->accessoryBookings,
			quotas: $this->quotas,
			ownerBookings: $this->ownerBookings,
		);
	}

	/**
	 * Default layout: bookable 15-minute slots around the clock, so times on quarter hours are aligned.
	 */
	public static function quarterHourSlots(): SlotLayout {
		return SlotLayout::fromSlots(array_map(
			static fn (int $start): SlotDefinition => new SlotDefinition(null, $start, $start + self::QUARTER_HOUR),
			range(0, SlotDefinition::MINUTES_PER_DAY - self::QUARTER_HOUR, self::QUARTER_HOUR),
		));
	}

	public static function time(string $local): DateTimeImmutable {
		return new DateTimeImmutable($local, new DateTimeZone(self::TZ));
	}
}
