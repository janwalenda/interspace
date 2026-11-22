<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation;

/**
 * Runs all rules and collects every violation.
 */
final class ReservationValidator {
	/**
	 * @param list<ReservationRule> $rules
	 */
	public function __construct(
		private readonly array $rules,
	) {
	}

	/**
	 * All rules in the order their violations are reported.
	 */
	public static function withDefaultRules(): self {
		return new self([
			new Rule\ResourceAvailableRule(),
			new Rule\PermissionRule(),
			new Rule\NotInPastRule(),
			new Rule\NoticeRule(),
			new Rule\DurationRule(),
			new Rule\MultiDayRule(),
			new Rule\ParticipantLimitRule(),
			new Rule\SlotAlignmentRule(),
			new Rule\BlackoutRule(),
			new Rule\ConflictRule(),
			new Rule\AccessoryResourceRule(),
			new Rule\AccessoryAvailabilityRule(),
			new Rule\QuotaRule(),
		]);
	}

	/**
	 * @return list<RuleViolation>
	 */
	public function validate(ReservationRequest $request): array {
		$violations = [];
		foreach ($this->rules as $rule) {
			array_push($violations, ...$rule->check($request));
		}
		return $violations;
	}
}
