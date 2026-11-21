<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Domain\Attribute;

use OCA\Interspace\Domain\Attribute\AttributeCheck;
use OCA\Interspace\Domain\Attribute\AttributeDefinition;
use OCA\Interspace\Domain\Attribute\AttributeError;
use OCA\Interspace\Domain\Attribute\AttributeValidator;
use OCA\Interspace\Domain\Enum\AttributeType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttributeValidator::class)]
#[CoversClass(AttributeCheck::class)]
#[CoversClass(AttributeError::class)]
#[CoversClass(AttributeDefinition::class)]
#[UsesClass(AttributeType::class)]
final class AttributeValidatorTest extends TestCase {
	private const COST_CENTER = 1;
	private const NOTES = 2;
	private const CATERING = 3;
	private const RECORDED = 4;
	private const INVOICE_DATE = 5;
	private const INTERNAL = 6;

	/**
	 * @return list<AttributeDefinition>
	 */
	private static function definitions(bool $costCenterRequired = false): array {
		return [
			new AttributeDefinition(self::COST_CENTER, 'Cost center', AttributeType::Text, $costCenterRequired, '^[A-Z]{2}-\d{3}$'),
			new AttributeDefinition(self::NOTES, 'Notes', AttributeType::Multiline),
			new AttributeDefinition(self::CATERING, 'Catering', AttributeType::Select, false, null, ['None', 'Coffee', 'Lunch']),
			new AttributeDefinition(self::RECORDED, 'Recorded', AttributeType::Checkbox),
			new AttributeDefinition(self::INVOICE_DATE, 'Invoice date', AttributeType::Date),
			new AttributeDefinition(self::INTERNAL, 'Internal note', AttributeType::Text, true, null, [], true),
		];
	}

	public function testValidValuesAreStoredInTheirNormalForm(): void {
		$check = (new AttributeValidator())->check(self::definitions(), [
			self::INTERNAL => ' Budget approved ',
			self::COST_CENTER => 'AB-123',
			self::NOTES => "Line one\nLine two",
			self::CATERING => 'Lunch',
			self::RECORDED => true,
			self::INVOICE_DATE => '2028-02-29',
		], true);

		self::assertSame([], $check->errors);
		self::assertSame([
			self::COST_CENTER => 'AB-123',
			self::NOTES => "Line one\nLine two",
			self::CATERING => 'Lunch',
			self::RECORDED => AttributeValidator::CHECKED,
			self::INVOICE_DATE => '2028-02-29',
			self::INTERNAL => 'Budget approved',
		], $check->values);
	}

	public function testEmptyValuesAreLeftOut(): void {
		$check = (new AttributeValidator())->check(self::definitions(), [self::COST_CENTER => '  ', self::RECORDED => false, self::NOTES => null, self::INTERNAL => 'x'], true);

		self::assertSame([], $check->errors);
		self::assertSame([self::INTERNAL => 'x'], $check->values);
	}

	/**
	 * @return iterable<string, array{int, mixed, string}>
	 */
	public static function invalidValueProvider(): iterable {
		yield 'pattern' => [self::COST_CENTER, 'ab-123', AttributeValidator::CODE_PATTERN];
		yield 'line break in single line' => [self::COST_CENTER, "AB-123\nAB-124", AttributeValidator::CODE_LINE_BREAK];
		yield 'too long' => [self::NOTES, str_repeat('x', AttributeValidator::MAX_LENGTH + 1), AttributeValidator::CODE_LENGTH];
		yield 'unknown option' => [self::CATERING, 'Dinner', AttributeValidator::CODE_OPTION];
		yield 'option in other case' => [self::CATERING, 'lunch', AttributeValidator::CODE_OPTION];
		yield 'checkbox as text' => [self::RECORDED, 'yes', AttributeValidator::CODE_TYPE];
		yield 'number as text' => [self::NOTES, 42, AttributeValidator::CODE_TYPE];
		yield 'no leap day' => [self::INVOICE_DATE, '2027-02-29', AttributeValidator::CODE_DATE];
		yield 'date with time' => [self::INVOICE_DATE, '2027-01-31T10:00', AttributeValidator::CODE_DATE];
		yield 'date in other format' => [self::INVOICE_DATE, '31.01.2027', AttributeValidator::CODE_DATE];
	}

	#[DataProvider('invalidValueProvider')]
	public function testInvalidValuesAreReported(int $attributeId, mixed $value, string $code): void {
		$check = (new AttributeValidator())->check(self::definitions(), [$attributeId => $value, self::INTERNAL => 'x'], true);

		self::assertEquals([$attributeId => $code], array_column(array_map(static fn (AttributeError $e): array => [$e->attributeId, $e->code], $check->errors), 1, 0));
		self::assertArrayNotHasKey($attributeId, $check->values);
	}

	public function testRequiredValuesAndUnknownAttributes(): void {
		$check = (new AttributeValidator())->check(self::definitions(true), [99 => 'x', 'name' => 'y'], true);

		self::assertSame([
			[self::COST_CENTER, AttributeValidator::CODE_REQUIRED],
			[self::INTERNAL, AttributeValidator::CODE_REQUIRED],
			[99, AttributeValidator::CODE_UNKNOWN],
			[0, AttributeValidator::CODE_UNKNOWN],
		], array_map(static fn (AttributeError $e): array => [$e->attributeId, $e->code], $check->errors));
		self::assertSame('Cost center is required', $check->errors[0]->message);
	}

	public function testAdminOnlyAttributesAreSkippedForOtherUsers(): void {
		$check = (new AttributeValidator())->check(self::definitions(), [self::INTERNAL => 'Changed by a user', self::CATERING => 'Coffee'], false);

		// Neither required nor taken over: the caller keeps the stored value.
		self::assertSame([], $check->errors);
		self::assertSame([self::CATERING => 'Coffee'], $check->values);
	}

	public function testRequiredCheckboxMustBeChecked(): void {
		$terms = [new AttributeDefinition(1, 'Terms accepted', AttributeType::Checkbox, true)];

		self::assertSame(AttributeValidator::CODE_REQUIRED, (new AttributeValidator())->check($terms, [1 => false], false)->errors[0]->code ?? null);
		self::assertSame([1 => '1'], (new AttributeValidator())->check($terms, [1 => true], false)->values);
	}

	/**
	 * @return iterable<string, array{string, bool}>
	 */
	public static function patternProvider(): iterable {
		yield 'simple' => ['^\d+$', true];
		yield 'with delimiter character' => ['^a~b$', true];
		yield 'unicode class' => ['^\p{Lu}', true];
		yield 'unbalanced' => ['^(a', false];
		yield 'bad quantifier' => ['*a', false];
	}

	#[DataProvider('patternProvider')]
	public function testPatternsAreCheckedBeforeUse(string $pattern, bool $valid): void {
		self::assertSame($valid, AttributeValidator::isValidPattern($pattern));
	}

	public function testPatternWithDelimiterCharacterMatches(): void {
		$check = (new AttributeValidator())->check([new AttributeDefinition(1, 'Code', AttributeType::Text, false, '^a~b$')], [1 => 'a~b'], false);

		self::assertSame([1 => 'a~b'], $check->values);
	}
}
