<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

/**
 * An external guest identified by email address.
 */
final readonly class GuestInput {
	public function __construct(
		public string $email,
		public ?string $name,
	) {
	}
}
