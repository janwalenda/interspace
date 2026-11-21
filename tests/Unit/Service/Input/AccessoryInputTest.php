<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Service\Input;

use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\AccessoryInput;
use OCA\Interspace\Service\Input\AccessoryResourceInput;
use OCA\Interspace\Service\Input\InputReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessoryInput::class)]
#[CoversClass(AccessoryResourceInput::class)]
#[UsesClass(InputReader::class)]
#[UsesClass(ValidationException::class)]
#[UsesClass(ValidationError::class)]
final class AccessoryInputTest extends TestCase {
	public function testValidInputIsNormalized(): void {
		$input = AccessoryInput::fromArray([
			'name' => ' Projector ',
			'description' => ' ',
			'quantity' => 3,
			'resources' => [['resourceId' => 2, 'minQuantity' => 0, 'maxQuantity' => 2], ['resourceId' => 5, 'minQuantity' => 1]],
		]);

		self::assertSame('Projector', $input->name);
		self::assertNull($input->description);
		self::assertSame(3, $input->quantity);
		// A minimum of 0 is no restriction.
		self::assertEquals([new AccessoryResourceInput(2, null, 2), new AccessoryResourceInput(5, 1, null)], $input->resources);
	}

	public function testQuantityAndResourcesAreOptional(): void {
		$input = AccessoryInput::fromArray(['name' => 'Whiteboard']);

		self::assertNull($input->quantity);
		self::assertSame([], $input->resources);
	}

	/**
	 * @return iterable<string, array{array<string, mixed>, list<array{string, string}>}>
	 */
	public static function invalidInputProvider(): iterable {
		yield 'nothing' => [[], [['name', 'required']]];
		yield 'negative quantity' => [['name' => 'Projector', 'quantity' => -1], [['quantity', 'out_of_range']]];
		yield 'resources not a list' => [['name' => 'Projector', 'resources' => ['a' => 1]], [['resources', 'invalid_type']]];
		yield 'invalid bindings' => [
			['name' => 'Projector', 'resources' => [['minQuantity' => 1], ['resourceId' => 2, 'minQuantity' => 3, 'maxQuantity' => 2], ['resourceId' => 2, 'maxQuantity' => 0]]],
			[['resources.0.resourceId', 'required'], ['resources.1.maxQuantity', AccessoryInput::CODE_MIN_GREATER_THAN_MAX], ['resources.2.maxQuantity', 'out_of_range'], ['resources.2.resourceId', AccessoryInput::CODE_DUPLICATE]],
		];
	}

	/**
	 * @param array<string, mixed> $data
	 * @param list<array{string, string}> $expected
	 */
	#[DataProvider('invalidInputProvider')]
	public function testAllErrorsAreReported(array $data, array $expected): void {
		try {
			AccessoryInput::fromArray($data);
			self::fail('Invalid input was accepted');
		} catch (ValidationException $e) {
			self::assertSame($expected, array_map(static fn (ValidationError $error): array => [$error->field, $error->code], $e->errors));
		}
	}
}
