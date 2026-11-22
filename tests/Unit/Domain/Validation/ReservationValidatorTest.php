<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Validation;

use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Domain\Recurrence\Occurrence;
use OCA\Interspace\Domain\Schedule\GeneratedSlot;
use OCA\Interspace\Domain\Schedule\SlotDefinition;
use OCA\Interspace\Domain\Schedule\SlotGenerator;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use OCA\Interspace\Domain\Validation\ExistingBooking;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ReservationRule;
use OCA\Interspace\Domain\Validation\ReservationValidator;
use OCA\Interspace\Domain\Validation\ResourceConstraints;
use OCA\Interspace\Domain\Validation\Rule;
use OCA\Interspace\Domain\Validation\RuleViolation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReservationValidator::class)]
#[UsesClass(ReservationRequest::class)]
#[UsesClass(ResourceConstraints::class)]
#[UsesClass(RuleViolation::class)]
#[UsesClass(ExistingBooking::class)]
#[UsesClass(Occurrence::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(SlotGenerator::class)]
#[UsesClass(GeneratedSlot::class)]
#[UsesClass(ResourceStatus::class)]
#[UsesClass(IsoWeekday::class)]
#[UsesClass(Rule\ResourceAvailableRule::class)]
#[UsesClass(Rule\PermissionRule::class)]
#[UsesClass(Rule\NotInPastRule::class)]
#[UsesClass(Rule\NoticeRule::class)]
#[UsesClass(Rule\DurationRule::class)]
#[UsesClass(Rule\MultiDayRule::class)]
#[UsesClass(Rule\ParticipantLimitRule::class)]
#[UsesClass(Rule\SlotAlignmentRule::class)]
#[UsesClass(Rule\BlackoutRule::class)]
#[UsesClass(Rule\ConflictRule::class)]
#[UsesClass(Rule\AccessoryResourceRule::class)]
#[UsesClass(Rule\AccessoryAvailabilityRule::class)]
#[UsesClass(Rule\QuotaRule::class)]
final class ReservationValidatorTest extends TestCase {
	public function testValidRequestHasNoViolations(): void {
		self::assertSame([], ReservationValidator::withDefaultRules()->validate(RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->build()));
	}

	public function testAllViolationsAreCollectedInRuleOrder(): void {
		$request = RequestBuilder::at('2026-11-19 10:00', '2026-11-19 10:10')
			->status(ResourceStatus::Unavailable)
			->withoutPermission()
			->participants(3)
			->booked('2026-11-19 10:00', '2026-11-19 11:00')
			->rules(['minDuration' => 30, 'maxParticipants' => 2])
			->build();

		$codes = array_map(static fn (RuleViolation $v): string => $v->code, ReservationValidator::withDefaultRules()->validate($request));

		self::assertSame([
			Rule\ResourceAvailableRule::CODE,
			Rule\PermissionRule::CODE,
			Rule\NotInPastRule::CODE,
			Rule\DurationRule::CODE_TOO_SHORT,
			Rule\ParticipantLimitRule::CODE,
			Rule\SlotAlignmentRule::CODE_NOT_ALIGNED,
			Rule\ConflictRule::CODE,
		], $codes);
	}

	public function testViolationsCarryParametersForClientMessages(): void {
		$request = RequestBuilder::at('2026-11-21 10:00', '2026-11-21 10:15')->rules(['minDuration' => 30])->build();

		$violations = ReservationValidator::withDefaultRules()->validate($request);

		self::assertCount(1, $violations);
		self::assertSame(Rule\DurationRule::CODE_TOO_SHORT, $violations[0]->code);
		self::assertSame(['minutes' => 30], $violations[0]->parameters);
		self::assertSame(RequestBuilder::RESOURCE_ID, $violations[0]->resourceId);
	}

	public function testCustomRulesCanBeComposed(): void {
		$alwaysFails = new class implements ReservationRule {
			#[\Override]
			public function check(ReservationRequest $request): array {
				return [new RuleViolation('custom', 'Always fails')];
			}
		};

		$violations = (new ReservationValidator([$alwaysFails, $alwaysFails]))->validate(RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->build());

		self::assertCount(2, $violations);
	}
}
