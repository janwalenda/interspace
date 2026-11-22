<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Service\Input;

use OCA\Interspace\Domain\Enum\QuotaPeriod;
use OCA\Interspace\Domain\Enum\QuotaUnit;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\InputReader;
use OCA\Interspace\Service\Input\QuotaInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(QuotaInput::class)]
#[UsesClass(InputReader::class)]
#[UsesClass(ValidationException::class)]
#[UsesClass(ValidationError::class)]
#[UsesClass(QuotaUnit::class)]
#[UsesClass(QuotaPeriod::class)]
final class QuotaInputTest extends TestCase {
	public function testValidInput(): void {
		$input = QuotaInput::fromArray(['unit' => 'hours', 'amount' => 8, 'period' => 'week', 'groupId' => '', 'resourceId' => 4]);

		self::assertSame(QuotaUnit::Hours, $input->unit);
		self::assertSame(8, $input->amount);
		self::assertSame(QuotaPeriod::Week, $input->period);
		self::assertNull($input->groupId);
		self::assertNull($input->scheduleId);
		self::assertSame(4, $input->resourceId);
	}

	public function testEveryProblemIsReported(): void {
		try {
			QuotaInput::fromArray(['unit' => 'minutes', 'amount' => 0, 'period' => 'decade', 'scheduleId' => 1, 'resourceId' => 2]);
			self::fail('Expected a validation error');
		} catch (ValidationException $e) {
			self::assertSame(['unit', 'amount', 'period', 'resourceId'], array_map(static fn (ValidationError $error): string => $error->field, $e->errors));
		}
	}
}
