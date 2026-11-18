<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation;

/**
 * One business rule a reservation must satisfy.
 */
interface ReservationRule {
	/**
	 * @return list<RuleViolation> empty if the request satisfies the rule
	 */
	public function check(ReservationRequest $request): array;
}
