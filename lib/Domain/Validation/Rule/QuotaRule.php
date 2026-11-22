<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Validation\Rule;

use DateTimeImmutable;
use OCA\Interspace\Domain\Enum\QuotaUnit;
use OCA\Interspace\Domain\Validation\QuotaLimit;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ReservationRule;
use OCA\Interspace\Domain\Validation\ResourceConstraints;
use OCA\Interspace\Domain\Validation\RuleViolation;

/**
 * The owner's reservations in a day, week, month or year must stay within the quotas that apply.
 * Every occurrence of a series counts in the period it starts in.
 */
final class QuotaRule implements ReservationRule {
	public const CODE = 'quota_exceeded';
	private const SECONDS_PER_MINUTE = 60;
	private const MINUTES_PER_HOUR = 60;

	#[\Override]
	public function check(ReservationRequest $request): array {
		$resourceIds = array_map(static fn (ResourceConstraints $r): int => $r->id, $request->resources);
		$violations = [];
		foreach ($request->quotas as $quota) {
			if (!$quota->covers($resourceIds)) {
				continue;
			}
			/** @var array<string, int> $used amount per period, in minutes or reservations */
			$used = [];
			foreach ($request->ownerBookings as $booking) {
				if ($quota->covers($booking->resourceIds)) {
					$key = $this->bucket($quota, $booking->start);
					$used[$key] = ($used[$key] ?? 0) + self::amount($quota, $booking->start, $booking->end);
				}
			}
			$limit = $quota->unit === QuotaUnit::Hours ? $quota->amount * self::MINUTES_PER_HOUR : $quota->amount;
			foreach ($request->occurrences as $occurrence) {
				$start = $occurrence->start->getTimestamp();
				$key = $this->bucket($quota, $start);
				$used[$key] = ($used[$key] ?? 0) + self::amount($quota, $start, $occurrence->end->getTimestamp());
				if ($used[$key] > $limit) {
					$violations[] = new RuleViolation(
						self::CODE,
						"The quota of {$quota->amount} {$quota->unit->key()} per {$quota->period->key()} is exceeded",
						null,
						$occurrence->start,
						['quotaId' => $quota->id, 'amount' => $quota->amount, 'unit' => $quota->unit->key(), 'period' => $quota->period->key()],
					);
					break;
				}
			}
		}
		return $violations;
	}

	private function bucket(QuotaLimit $quota, int $timestamp): string {
		return $quota->period->bucket((new DateTimeImmutable('@' . $timestamp))->setTimezone($quota->timeZone), $quota->weekStart);
	}

	private static function amount(QuotaLimit $quota, int $start, int $end): int {
		return $quota->unit === QuotaUnit::Hours ? intdiv($end - $start, self::SECONDS_PER_MINUTE) : 1;
	}
}
