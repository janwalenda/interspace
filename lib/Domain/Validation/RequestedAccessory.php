<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation;

/**
 * An accessory relevant to a reservation: requested by it, or required by a booked resource.
 */
final readonly class RequestedAccessory {
	/**
	 * @param int $quantity requested per occurrence; 0 if not requested
	 * @param int|null $available stock; null means unlimited
	 * @param list<AccessoryBinding> $bindings resources it goes with; empty means every resource
	 */
	public function __construct(
		public int $id,
		public string $name,
		public int $quantity,
		public ?int $available = null,
		public array $bindings = [],
	) {
	}
}
