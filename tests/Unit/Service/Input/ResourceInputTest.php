<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Service\Input;

use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\InputReader;
use OCA\Interspace\Service\Input\PermissionInput;
use OCA\Interspace\Service\Input\ResourceInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ResourceInput::class)]
#[CoversClass(PermissionInput::class)]
#[CoversClass(InputReader::class)]
#[UsesClass(ValidationException::class)]
#[UsesClass(ValidationError::class)]
#[UsesClass(ResourceStatus::class)]
#[UsesClass(PermissionLevel::class)]
#[UsesClass(PrincipalType::class)]
final class ResourceInputTest extends TestCase {
	public function testFullResourceIsNormalized(): void {
		$input = ResourceInput::fromArray([
			'scheduleId' => 1, 'typeId' => 2, 'groupId' => 3, 'name' => ' Room A ', 'description' => 'Big',
			'location' => ' Floor 1 ', 'status' => 'unavailable', 'statusReason' => 'Renovation',
			'minDuration' => 15, 'maxDuration' => 240, 'minNotice' => 0, 'maxNotice' => 43200, 'bufferTime' => 10,
			'maxParticipants' => 8, 'allowMultiDay' => true, 'requiresApproval' => true, 'color' => '#0082C9', 'sortOrder' => -5,
		]);

		self::assertSame('Room A', $input->name);
		self::assertSame('Floor 1', $input->location);
		self::assertSame(ResourceStatus::Unavailable, $input->status);
		self::assertSame('#0082c9', $input->color);
		self::assertSame(0, $input->minNotice);
		self::assertSame(-5, $input->sortOrder);
		self::assertTrue($input->allowMultiDay);
		self::assertTrue($input->requiresApproval);
	}

	public function testMinimalResourceUsesDefaults(): void {
		$input = ResourceInput::fromArray(['scheduleId' => 1, 'name' => 'Room']);

		self::assertSame(ResourceStatus::Available, $input->status);
		self::assertNull($input->typeId);
		self::assertNull($input->maxDuration);
		self::assertFalse($input->allowMultiDay);
		self::assertFalse($input->requiresApproval);
	}

	/**
	 * @return iterable<string, array{array<string, mixed>, list<array{string, string}>}>
	 */
	public static function invalidResourceProvider(): iterable {
		yield 'missing required fields' => [[], [['scheduleId', 'required'], ['name', 'required']]];
		yield 'unknown status' => [['scheduleId' => 1, 'name' => 'A', 'status' => 'broken'], [['status', 'invalid']]];
		yield 'zero duration' => [['scheduleId' => 1, 'name' => 'A', 'minDuration' => 0], [['minDuration', 'out_of_range']]];
		yield 'negative notice' => [['scheduleId' => 1, 'name' => 'A', 'minNotice' => -1], [['minNotice', 'out_of_range']]];
		yield 'buffer longer than a day' => [['scheduleId' => 1, 'name' => 'A', 'bufferTime' => ResourceInput::MAX_BUFFER + 1], [['bufferTime', 'out_of_range']]];
		yield 'invalid color' => [['scheduleId' => 1, 'name' => 'A', 'color' => 'blue'], [['color', ResourceInput::CODE_INVALID_COLOR]]];
		yield 'min duration above max' => [['scheduleId' => 1, 'name' => 'A', 'minDuration' => 60, 'maxDuration' => 30], [['maxDuration', ResourceInput::CODE_MIN_GREATER_THAN_MAX]]];
		yield 'min notice above max' => [['scheduleId' => 1, 'name' => 'A', 'minNotice' => 60, 'maxNotice' => 30], [['maxNotice', ResourceInput::CODE_MIN_GREATER_THAN_MAX]]];
		yield 'flag as string' => [['scheduleId' => 1, 'name' => 'A', 'requiresApproval' => 'yes'], [['requiresApproval', 'invalid_type']]];
	}

	/**
	 * @param array<string, mixed> $data
	 * @param list<array{string, string}> $expected
	 */
	#[DataProvider('invalidResourceProvider')]
	public function testInvalidResourcesReportAllErrors(array $data, array $expected): void {
		try {
			ResourceInput::fromArray($data);
			self::fail('Invalid input was accepted');
		} catch (ValidationException $e) {
			self::assertSame($expected, array_map(static fn (ValidationError $error): array => [$error->field, $error->code], $e->errors));
		}
	}

	public function testPermissionEntriesAreParsed(): void {
		$entries = PermissionInput::listFromArray(['permissions' => [
			['type' => 'group', 'id' => 'staff', 'level' => 'view'],
			['type' => 'user', 'id' => 'alice', 'level' => 'book'],
		]]);

		self::assertEquals([
			new PermissionInput(PrincipalType::Group, 'staff', PermissionLevel::View),
			new PermissionInput(PrincipalType::User, 'alice', PermissionLevel::Book),
		], $entries);
		self::assertSame([], PermissionInput::listFromArray(['permissions' => []]));
	}

	/**
	 * @return iterable<string, array{list<mixed>, list<array{string, string}>}>
	 */
	public static function invalidPermissionProvider(): iterable {
		yield 'missing fields' => [[[]], [['permissions.0.type', 'required'], ['permissions.0.id', 'required'], ['permissions.0.level', 'required']]];
		yield 'missing level' => [[['type' => 'user', 'id' => 'alice']], [['permissions.0.level', 'required']]];
		yield 'unknown values' => [[['type' => 'team', 'id' => 'x', 'level' => 'admin']], [['permissions.0.type', 'invalid'], ['permissions.0.level', 'invalid']]];
		yield 'duplicate principal' => [[['type' => 'user', 'id' => 'alice', 'level' => 'view'], ['type' => 'user', 'id' => 'alice', 'level' => 'book']], [['permissions.1', PermissionInput::CODE_DUPLICATE]]];
		yield 'entry not an object' => [['alice'], [['permissions.0', 'invalid_type']]];
	}

	/**
	 * @param list<mixed> $permissions
	 * @param list<array{string, string}> $expected
	 */
	#[DataProvider('invalidPermissionProvider')]
	public function testInvalidPermissionEntries(array $permissions, array $expected): void {
		try {
			PermissionInput::listFromArray(['permissions' => $permissions]);
			self::fail('Invalid permissions were accepted');
		} catch (ValidationException $e) {
			self::assertSame($expected, array_map(static fn (ValidationError $error): array => [$error->field, $error->code], $e->errors));
		}
	}
}
