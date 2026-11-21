<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Service\Input;

use OCA\Interspace\Domain\Attribute\AttributeValidator;
use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCA\Interspace\Domain\Enum\AttributeType;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\AttributeInput;
use OCA\Interspace\Service\Input\InputReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttributeInput::class)]
#[UsesClass(InputReader::class)]
#[UsesClass(AttributeValidator::class)]
#[UsesClass(AttributeEntity::class)]
#[UsesClass(AttributeType::class)]
#[UsesClass(ValidationException::class)]
#[UsesClass(ValidationError::class)]
final class AttributeInputTest extends TestCase {
	public function testValidInput(): void {
		$input = AttributeInput::fromArray([
			'entity' => 'reservation', 'type' => 'text', 'label' => ' Cost center ', 'required' => true,
			'pattern' => '^[A-Z]{2}-\d{3}$', 'options' => ['ignored'], 'adminOnly' => true, 'sortOrder' => -2,
		]);

		self::assertSame(AttributeEntity::Reservation, $input->entity);
		self::assertSame(AttributeType::Text, $input->type);
		self::assertSame('Cost center', $input->label);
		self::assertTrue($input->required);
		self::assertSame('^[A-Z]{2}-\d{3}$', $input->pattern);
		// Options only belong to select lists.
		self::assertSame([], $input->options);
		self::assertTrue($input->adminOnly);
		self::assertSame(-2, $input->sortOrder);
	}

	public function testSelectListsKeepTheirOptionsAndDropPatterns(): void {
		$input = AttributeInput::fromArray(['entity' => 'resource_type', 'type' => 'select', 'label' => 'Size', 'pattern' => '^x', 'options' => [' Small ', 'Large']]);

		self::assertSame(['Small', 'Large'], $input->options);
		self::assertNull($input->pattern);
		self::assertFalse($input->required);
		self::assertSame(0, $input->sortOrder);
	}

	/**
	 * @return iterable<string, array{array<string, mixed>, list<array{string, string}>}>
	 */
	public static function invalidInputProvider(): iterable {
		yield 'nothing' => [[], [['entity', 'required'], ['type', 'required'], ['label', 'required']]];
		yield 'unknown kinds' => [['entity' => 'user', 'type' => 'number', 'label' => 'X'], [['entity', 'invalid'], ['type', 'invalid']]];
		yield 'broken pattern' => [['entity' => 'resource', 'type' => 'multiline', 'label' => 'X', 'pattern' => '(a'], [['pattern', AttributeInput::CODE_INVALID_PATTERN]]];
		yield 'select without options' => [['entity' => 'resource', 'type' => 'select', 'label' => 'X'], [['options', AttributeInput::CODE_OPTIONS_REQUIRED]]];
		yield 'option twice' => [['entity' => 'resource', 'type' => 'select', 'label' => 'X', 'options' => ['A', 'A']], [['options.1', AttributeInput::CODE_DUPLICATE]]];
		yield 'empty option' => [['entity' => 'resource', 'type' => 'select', 'label' => 'X', 'options' => ['']], [['options.0', 'invalid_type']]];
	}

	/**
	 * @param array<string, mixed> $data
	 * @param list<array{string, string}> $expected
	 */
	#[DataProvider('invalidInputProvider')]
	public function testAllErrorsAreReported(array $data, array $expected): void {
		try {
			AttributeInput::fromArray($data);
			self::fail('Invalid input was accepted');
		} catch (ValidationException $e) {
			self::assertSame($expected, array_map(static fn (ValidationError $error): array => [$error->field, $error->code], $e->errors));
		}
	}
}
