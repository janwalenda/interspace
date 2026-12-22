<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Service\Input;

use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\AreaInput;
use OCA\Interspace\Service\Input\InputReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AreaInput::class)]
#[UsesClass(InputReader::class)]
#[UsesClass(ValidationException::class)]
#[UsesClass(ValidationError::class)]
final class AreaInputTest extends TestCase {
	public function testValidInputIsNormalized(): void {
		$input = AreaInput::fromArray(['name' => ' District ', 'description' => ' ', 'parentId' => 3, 'sortOrder' => 2]);

		self::assertSame('District', $input->name);
		self::assertNull($input->description);
		self::assertSame(3, $input->parentId);
		self::assertSame(2, $input->sortOrder);
	}

	public function testParentAndSortOrderAreOptional(): void {
		$input = AreaInput::fromArray(['name' => 'State']);

		self::assertNull($input->parentId);
		self::assertSame(0, $input->sortOrder);
	}

	public function testInvalidFieldsAreReportedTogether(): void {
		try {
			AreaInput::fromArray(['name' => '', 'parentId' => 0, 'sortOrder' => AreaInput::MAX_SORT_ORDER + 1]);
			self::fail('Invalid input was accepted');
		} catch (ValidationException $e) {
			self::assertSame(
				['name', 'parentId', 'sortOrder'],
				array_map(static fn (ValidationError $error): string => $error->field, $e->errors),
			);
		}
	}
}
