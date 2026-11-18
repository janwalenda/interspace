<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation;

use DateTimeZone;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Domain\Schedule\SlotLayout;

/**
 * Booking rules of one resource together with its schedule's layout and time zone.
 * Durations and notice periods are minutes; null means "no restriction".
 */
final readonly class ResourceConstraints {
	public function __construct(
		public int $id,
		public string $name,
		public ResourceStatus $status,
		public SlotLayout $layout,
		public DateTimeZone $timeZone,
		public ?int $minDuration = null,
		public ?int $maxDuration = null,
		public ?int $minNotice = null,
		public ?int $maxNotice = null,
		public ?int $bufferTime = null,
		public ?int $maxParticipants = null,
		public bool $allowMultiDay = false,
	) {
	}
}
