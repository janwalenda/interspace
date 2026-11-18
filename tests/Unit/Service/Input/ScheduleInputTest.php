<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Service\Input;

use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Schedule\SlotDefinition;
use OCA\Interspace\Domain\Schedule\SlotLayout;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\InputReader;
use OCA\Interspace\Service\Input\ScheduleInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ScheduleInput::class)]
#[CoversClass(InputReader::class)]
#[CoversClass(ValidationException::class)]
#[CoversClass(ValidationError::class)]
#[UsesClass(SlotDefinition::class)]
#[UsesClass(SlotLayout::class)]
#[UsesClass(IsoWeekday::class)]
final class ScheduleInputTest extends TestCase {
	public function testValidInputIsNormalized(): void {
		$input = ScheduleInput::fromArray([
			'name' => '  Main building ',
			'description' => '   ',
			'timezone' => 'Europe/Berlin',
			'weekStart' => 7,
			'daysVisible' => 5,
			'slots' => [
				['startMinute' => 480, 'endMinute' => 720, 'label' => 'Morning'],
				['weekday' => 6, 'startMinute' => 600, 'endMinute' => 660, 'bookable' => false],
			],
		]);

		self::assertSame('Main building', $input->name);
		self::assertNull($input->description);
		self::assertSame('Europe/Berlin', $input->timezone);
		self::assertSame(IsoWeekday::Sunday, $input->weekStart);
		self::assertSame(5, $input->daysVisible);
		self::assertCount(2, $input->layout->slots);
		self::assertFalse($input->layout->slotsFor(IsoWeekday::Saturday)[0]->bookable);
		self::assertSame('Morning', $input->layout->slotsFor(IsoWeekday::Monday)[0]->label);
	}

	public function testDefaultsForOptionalFields(): void {
		$input = ScheduleInput::fromArray(['name' => 'A', 'timezone' => 'UTC', 'slots' => [['startMinute' => 0, 'endMinute' => 60]]]);

		self::assertSame(IsoWeekday::Monday, $input->weekStart);
		self::assertSame(ScheduleInput::MAX_DAYS_VISIBLE, $input->daysVisible);
		self::assertTrue($input->layout->slots[0]->bookable);
	}

	/**
	 * @return iterable<string, array{array<string, mixed>, list<array{string, string}>}>
	 */
	public static function invalidInputProvider(): iterable {
		$slot = ['startMinute' => 480, 'endMinute' => 720];
		yield 'everything missing' => [[], [['name', 'required'], ['timezone', 'required'], ['slots', 'required']]];
		yield 'name too long' => [['name' => str_repeat('a', 256), 'timezone' => 'UTC', 'slots' => [$slot]], [['name', 'invalid_length']]];
		yield 'unknown time zone' => [['name' => 'A', 'timezone' => 'Mars/Olympus', 'slots' => [$slot]], [['timezone', 'unknown_timezone']]];
		yield 'week start out of range' => [['name' => 'A', 'timezone' => 'UTC', 'weekStart' => 8, 'slots' => [$slot]], [['weekStart', 'out_of_range']]];
		yield 'days visible as string' => [['name' => 'A', 'timezone' => 'UTC', 'daysVisible' => '5', 'slots' => [$slot]], [['daysVisible', 'invalid_type']]];
		yield 'description not text' => [['name' => 'A', 'timezone' => 'UTC', 'description' => 5, 'slots' => [$slot]], [['description', 'invalid_type']]];
		yield 'slots not a list' => [['name' => 'A', 'timezone' => 'UTC', 'slots' => ['a' => $slot]], [['slots', 'invalid_type'], ['slots', 'required']]];
		yield 'slot not an object' => [['name' => 'A', 'timezone' => 'UTC', 'slots' => [$slot, 5]], [['slots.1', 'invalid_type']]];
		yield 'slot fields' => [['name' => 'A', 'timezone' => 'UTC', 'slots' => [['weekday' => 0, 'endMinute' => 2000, 'bookable' => 'yes']]], [
			['slots.0.weekday', 'out_of_range'], ['slots.0.startMinute', 'required'], ['slots.0.endMinute', 'out_of_range'], ['slots.0.bookable', 'invalid_type'],
		]];
		yield 'reversed slot' => [['name' => 'A', 'timezone' => 'UTC', 'slots' => [['startMinute' => 720, 'endMinute' => 480]]], [['slots.0', 'invalid_slot']]];
		yield 'overlapping slots' => [['name' => 'A', 'timezone' => 'UTC', 'slots' => [$slot, ['startMinute' => 600, 'endMinute' => 800]]], [['slots', 'overlapping_slots']]];
	}

	/**
	 * @param array<string, mixed> $data
	 * @param list<array{string, string}> $expected field and code of every expected error
	 */
	#[DataProvider('invalidInputProvider')]
	public function testAllErrorsAreReported(array $data, array $expected): void {
		try {
			ScheduleInput::fromArray($data);
			self::fail('Invalid input was accepted');
		} catch (ValidationException $e) {
			self::assertSame($expected, array_map(static fn (ValidationError $error): array => [$error->field, $error->code], $e->errors));
			self::assertStringContainsString($expected[0][0], $e->getMessage());
		}
	}

	public function testSingleErrorFactory(): void {
		$e = ValidationException::single('from', 'invalid', 'Bad date');

		self::assertSame([['field' => 'from', 'code' => 'invalid', 'message' => 'Bad date']], array_map(static fn (ValidationError $error): array => $error->toArray(), $e->errors));
		self::assertSame('from: Bad date', $e->getMessage());
	}
}
