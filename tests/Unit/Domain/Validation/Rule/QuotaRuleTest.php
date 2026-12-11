<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Validation\Rule;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Enum\QuotaPeriod;
use OCA\Interspace\Domain\Enum\QuotaUnit;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Domain\Recurrence\Occurrence;
use OCA\Interspace\Domain\Schedule\SlotDefinition;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use OCA\Interspace\Domain\Validation\OwnerBooking;
use OCA\Interspace\Domain\Validation\QuotaLimit;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ResourceConstraints;
use OCA\Interspace\Domain\Validation\Rule\QuotaRule;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCA\Interspace\Tests\Unit\Domain\Validation\RequestBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(QuotaRule::class)]
#[CoversClass(QuotaLimit::class)]
#[CoversClass(OwnerBooking::class)]
#[CoversClass(QuotaPeriod::class)]
#[UsesClass(QuotaUnit::class)]
#[UsesClass(IsoWeekday::class)]
#[UsesClass(ReservationRequest::class)]
#[UsesClass(ResourceConstraints::class)]
#[UsesClass(RuleViolation::class)]
#[UsesClass(Occurrence::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(ResourceStatus::class)]
final class QuotaRuleTest extends TestCase {
	/**
	 * @return iterable<string, array{RequestBuilder, int}>
	 */
	public static function requestProvider(): iterable {
		// 2026-11-25 is a Wednesday.
		$at = static fn (): RequestBuilder => RequestBuilder::at('2026-11-25 10:00', '2026-11-25 12:00');
		yield 'no quota' => [$at(), 0];
		yield 'hours within the day' => [$at()->quota(QuotaUnit::Hours, 3, QuotaPeriod::Day)->ownBooking('2026-11-25 08:00', '2026-11-25 09:00'), 0];
		yield 'hours over the day' => [$at()->quota(QuotaUnit::Hours, 2, QuotaPeriod::Day)->ownBooking('2026-11-25 08:00', '2026-11-25 09:00'), 1];
		yield 'other day does not count' => [$at()->quota(QuotaUnit::Hours, 2, QuotaPeriod::Day)->ownBooking('2026-11-24 08:00', '2026-11-24 12:00'), 0];
		yield 'same week counts' => [$at()->quota(QuotaUnit::Reservations, 2, QuotaPeriod::Week)->ownBooking('2026-11-23 08:00', '2026-11-23 09:00')->ownBooking('2026-11-29 08:00', '2026-11-29 09:00'), 1];
		yield 'week starting on Sunday' => [$at()->quota(QuotaUnit::Reservations, 2, QuotaPeriod::Week, [], IsoWeekday::Sunday)->ownBooking('2026-11-23 08:00', '2026-11-23 09:00')->ownBooking('2026-11-29 08:00', '2026-11-29 09:00'), 0];
		yield 'month' => [$at()->quota(QuotaUnit::Reservations, 1, QuotaPeriod::Month)->ownBooking('2026-11-02 08:00', '2026-11-02 09:00'), 1];
		yield 'next month' => [$at()->quota(QuotaUnit::Reservations, 1, QuotaPeriod::Month)->ownBooking('2026-12-02 08:00', '2026-12-02 09:00'), 0];
		yield 'year' => [$at()->quota(QuotaUnit::Hours, 10, QuotaPeriod::Year)->ownBooking('2026-01-05 08:00', '2026-01-05 17:00'), 1];
		yield 'quota of another resource' => [$at()->quota(QuotaUnit::Reservations, 1, QuotaPeriod::Day, [RequestBuilder::RESOURCE_ID + 1])->ownBooking('2026-11-25 08:00', '2026-11-25 09:00'), 0];
		yield 'bookings of other resources do not count' => [$at()->quota(QuotaUnit::Reservations, 1, QuotaPeriod::Day, [RequestBuilder::RESOURCE_ID])->ownBooking('2026-11-25 08:00', '2026-11-25 09:00', [99]), 0];
		yield 'series occurrences add up' => [
			$at()->occurrence('2026-11-26 10:00', '2026-11-26 12:00')->occurrence('2026-11-27 10:00', '2026-11-27 12:00')->quota(QuotaUnit::Reservations, 2, QuotaPeriod::Week),
			1,
		];
		yield 'each quota reports once' => [
			$at()->occurrence('2026-11-26 10:00', '2026-11-26 12:00')->quota(QuotaUnit::Hours, 1, QuotaPeriod::Day)->quota(QuotaUnit::Reservations, 5, QuotaPeriod::Week),
			1,
		];
	}

	#[DataProvider('requestProvider')]
	public function testCheck(RequestBuilder $builder, int $expected): void {
		$violations = (new QuotaRule())->check($builder->build());

		self::assertCount($expected, $violations);
		foreach ($violations as $violation) {
			self::assertSame(QuotaRule::CODE, $violation->code);
		}
	}

	public function testViolationDescribesTheQuota(): void {
		$violations = (new QuotaRule())->check(RequestBuilder::at('2026-11-25 10:00', '2026-11-25 12:00')->occurrence('2026-11-26 10:00', '2026-11-26 12:00')->quota(QuotaUnit::Hours, 3, QuotaPeriod::Week)->build());

		self::assertSame(['quotaId' => 1, 'amount' => 3, 'unit' => 'hours', 'period' => 'week'], $violations[0]->parameters ?? null);
		self::assertSame('2026-11-26', $violations[0]->occurrenceStart?->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d'));
		self::assertSame('The quota of 3 hours per week is exceeded', $violations[0]->message);
	}

	public function testPeriodsInTheScheduleTimeZone(): void {
		$local = new DateTimeImmutable('2027-01-03 23:30', new DateTimeZone('Europe/Berlin'));

		self::assertSame('2027-01-03', QuotaPeriod::Day->bucket($local, IsoWeekday::Monday));
		self::assertSame('2026-12-28', QuotaPeriod::Week->bucket($local, IsoWeekday::Monday));
		self::assertSame('2027-01-03', QuotaPeriod::Week->bucket($local, IsoWeekday::Sunday));
		self::assertSame('2027-01', QuotaPeriod::Month->bucket($local, IsoWeekday::Monday));
		self::assertSame('2027', QuotaPeriod::Year->bucket($local, IsoWeekday::Monday));
	}
}
