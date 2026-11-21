<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Validation\Rule;

use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Domain\Recurrence\Occurrence;
use OCA\Interspace\Domain\Schedule\SlotDefinition;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use OCA\Interspace\Domain\Validation\AccessoryBinding;
use OCA\Interspace\Domain\Validation\ExistingAccessoryBooking;
use OCA\Interspace\Domain\Validation\RequestedAccessory;
use OCA\Interspace\Domain\Validation\ReservationRequest;
use OCA\Interspace\Domain\Validation\ResourceConstraints;
use OCA\Interspace\Domain\Validation\Rule\AccessoryResourceRule;
use OCA\Interspace\Domain\Validation\RuleViolation;
use OCA\Interspace\Tests\Unit\Domain\Validation\RequestBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessoryResourceRule::class)]
#[CoversClass(AccessoryBinding::class)]
#[UsesClass(RequestedAccessory::class)]
#[UsesClass(ExistingAccessoryBooking::class)]
#[UsesClass(ReservationRequest::class)]
#[UsesClass(ResourceConstraints::class)]
#[UsesClass(RuleViolation::class)]
#[UsesClass(Occurrence::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(ResourceStatus::class)]
final class AccessoryResourceRuleTest extends TestCase {
	private const OTHER_RESOURCE = 2;

	/**
	 * @return iterable<string, array{RequestBuilder, list<array{string, int|null}>}> expected code and resource per violation
	 */
	public static function requestProvider(): iterable {
		$hour = static fn (): RequestBuilder => RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00');
		$here = RequestBuilder::RESOURCE_ID;
		$there = self::OTHER_RESOURCE;
		yield 'unbound' => [$hour()->accessory(3), []];
		yield 'bound to the resource' => [$hour()->accessory(1, null, [new AccessoryBinding($here)]), []];
		yield 'bound elsewhere' => [$hour()->accessory(1, null, [new AccessoryBinding($there)]), [[AccessoryResourceRule::CODE_NOT_OFFERED, null]]];
		yield 'bound elsewhere, not requested' => [$hour()->accessory(0, null, [new AccessoryBinding($there, 1)]), []];
		yield 'within limits' => [$hour()->accessory(2, null, [new AccessoryBinding($here, 1, 2)]), []];
		yield 'required but missing' => [$hour()->accessory(0, null, [new AccessoryBinding($here, 1)]), [[AccessoryResourceRule::CODE_TOO_FEW, $here]]];
		yield 'too few' => [$hour()->accessory(1, null, [new AccessoryBinding($here, 2)]), [[AccessoryResourceRule::CODE_TOO_FEW, $here]]];
		yield 'too many' => [$hour()->accessory(3, null, [new AccessoryBinding($here, null, 2)]), [[AccessoryResourceRule::CODE_TOO_MANY, $here]]];
		yield 'limits of every booked resource' => [
			$hour()->alsoResource($there, 'Room B')->accessory(3, null, [new AccessoryBinding($here, null, 4), new AccessoryBinding($there, null, 2)]),
			[[AccessoryResourceRule::CODE_TOO_MANY, $there]],
		];
		yield 'one of several resources is enough' => [
			$hour()->alsoResource($there, 'Room B')->accessory(1, null, [new AccessoryBinding($there)]),
			[],
		];
	}

	/**
	 * @param list<array{string, int|null}> $expected
	 */
	#[DataProvider('requestProvider')]
	public function testCheck(RequestBuilder $builder, array $expected): void {
		$violations = (new AccessoryResourceRule())->check($builder->build());

		self::assertSame($expected, array_map(static fn (RuleViolation $v): array => [$v->code, $v->resourceId], $violations));
	}

	public function testViolationsNameAccessoryAndLimit(): void {
		$rule = new AccessoryResourceRule();

		$tooMany = $rule->check(RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->accessory(3, null, [new AccessoryBinding(RequestBuilder::RESOURCE_ID, null, 2)])->build());
		$notOffered = $rule->check(RequestBuilder::at('2026-11-21 10:00', '2026-11-21 11:00')->accessory(1, null, [new AccessoryBinding(self::OTHER_RESOURCE)])->build());

		self::assertSame(['accessory' => 'Projector', 'quantity' => 2], $tooMany[0]->parameters ?? null);
		self::assertSame('Room A allows at most 2 × Projector', $tooMany[0]->message);
		self::assertSame(['accessory' => 'Projector'], $notOffered[0]->parameters ?? null);
		self::assertSame('Projector cannot be booked with Room A', $notOffered[0]->message);
	}
}
