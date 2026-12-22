<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

use DateTimeZone;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Schedule\InvalidSlotLayoutException;
use OCA\Interspace\Domain\Schedule\SlotDefinition;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use OCA\Interspace\Exception\ValidationException;

/**
 * Validated data for creating or updating a schedule.
 */
final readonly class ScheduleInput {
	public const MAX_NAME_LENGTH = 255;
	public const MAX_TIMEZONE_LENGTH = 64;
	public const MAX_DAYS_VISIBLE = 7;
	public const CODE_UNKNOWN_TIMEZONE = 'unknown_timezone';
	public const CODE_INVALID_SLOT = 'invalid_slot';
	public const CODE_OVERLAPPING_SLOTS = 'overlapping_slots';
	private const MAX_ID = PHP_INT_MAX;

	public function __construct(
		public string $name,
		public ?string $description,
		public string $timezone,
		public IsoWeekday $weekStart,
		public int $daysVisible,
		public SlotLayout $layout,
		public ?int $areaId = null,
	) {
	}

	/**
	 * @param array<array-key, mixed> $data
	 * @throws ValidationException listing every invalid field
	 */
	public static function fromArray(array $data): self {
		$input = new InputReader($data);
		$name = $input->requiredString('name', self::MAX_NAME_LENGTH);
		$description = $input->optionalString('description');
		$timezone = $input->requiredString('timezone', self::MAX_TIMEZONE_LENGTH);
		if ($timezone !== '' && !in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
			$input->error('timezone', self::CODE_UNKNOWN_TIMEZONE, "Unknown time zone \"{$timezone}\"");
		}
		$weekStart = IsoWeekday::from($input->int('weekStart', IsoWeekday::Monday->value, IsoWeekday::Monday->value, IsoWeekday::Sunday->value));
		$daysVisible = $input->int('daysVisible', self::MAX_DAYS_VISIBLE, 1, self::MAX_DAYS_VISIBLE);
		$areaId = $input->optionalInt('areaId', 1, self::MAX_ID);

		$slots = [];
		$slotData = $input->listOfObjects('slots');
		if ($slotData === []) {
			$input->error('slots', InputReader::CODE_REQUIRED, 'At least one slot is required');
		}
		foreach ($slotData as $index => $item) {
			$slot = self::readSlot(new InputReader($item, "slots.{$index}."), $input, "slots.{$index}");
			if ($slot !== null) {
				$slots[] = $slot;
			}
		}

		$layout = SlotLayout::fromSlots([]);
		try {
			$layout = SlotLayout::fromSlots($slots);
		} catch (InvalidSlotLayoutException $e) {
			$input->error('slots', self::CODE_OVERLAPPING_SLOTS, $e->getMessage());
		}

		$input->throwIfInvalid();
		return new self($name, $description, $timezone, $weekStart, $daysVisible, $layout, $areaId);
	}

	private static function readSlot(InputReader $slot, InputReader $parent, string $field): ?SlotDefinition {
		$weekday = $slot->optionalInt('weekday', IsoWeekday::Monday->value, IsoWeekday::Sunday->value);
		$start = $slot->requiredInt('startMinute', 0, SlotDefinition::MINUTES_PER_DAY);
		$end = $slot->requiredInt('endMinute', 0, SlotDefinition::MINUTES_PER_DAY);
		$bookable = $slot->bool('bookable', true);
		$label = $slot->optionalString('label', SlotDefinition::MAX_LABEL_LENGTH);
		$parent->merge($slot);
		if ($slot->hasErrors()) {
			return null;
		}
		try {
			return new SlotDefinition($weekday === null ? null : IsoWeekday::from($weekday), $start, $end, $bookable, $label);
		} catch (InvalidSlotLayoutException $e) {
			$parent->error($field, self::CODE_INVALID_SLOT, $e->getMessage());
			return null;
		}
	}
}
