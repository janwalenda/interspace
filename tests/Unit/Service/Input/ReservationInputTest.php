<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Service\Input;

use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Recurrence\RecurrenceRule;
use OCA\Interspace\Domain\Recurrence\RecurrenceType;
use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;
use OCA\Interspace\Service\Input\AccessoryQuantity;
use OCA\Interspace\Service\Input\GuestInput;
use OCA\Interspace\Service\Input\InputReader;
use OCA\Interspace\Service\Input\ReservationInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReservationInput::class)]
#[CoversClass(GuestInput::class)]
#[CoversClass(AccessoryQuantity::class)]
#[CoversClass(InputReader::class)]
#[UsesClass(RecurrenceRule::class)]
#[UsesClass(IsoWeekday::class)]
#[UsesClass(ValidationException::class)]
#[UsesClass(ValidationError::class)]
final class ReservationInputTest extends TestCase {
	private const VALID = [
		'resourceIds' => [3, 1, 3],
		'title' => ' Weekly sync ',
		'start' => '2027-01-11T10:00:00+01:00',
		'end' => '2027-01-11T11:00:00+01:00',
	];

	public function testValidInputIsNormalized(): void {
		$input = ReservationInput::fromArray(self::VALID + [
			'description' => 'Agenda',
			'recurrence' => ['type' => 'weekly', 'weekdays' => [1], 'count' => 4],
			'participants' => [' bob '],
			'invitees' => ['carol'],
			'guests' => [['email' => 'Guest@Example.com', 'name' => 'Guest']],
			'accessories' => [['id' => 4, 'quantity' => 2]],
			'attributes' => [['attributeId' => 3, 'value' => 'AB-123']],
		]);

		self::assertSame([3, 1], $input->resourceIds);
		self::assertSame('Weekly sync', $input->title);
		self::assertSame('2027-01-11T09:00:00+00:00', $input->start->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));
		self::assertSame(RecurrenceType::Weekly, $input->recurrence?->type);
		self::assertSame(['bob'], $input->participants);
		self::assertEquals([new GuestInput('guest@example.com', 'Guest')], $input->guests);
		self::assertSame(3, $input->participantCount());
		self::assertNull($input->withoutRecurrence()->recurrence);
		self::assertSame($input->title, $input->withoutRecurrence()->title);
		self::assertEquals([new AccessoryQuantity(4, 2)], $input->accessories);
		self::assertSame([4 => 2], $input->accessoryQuantities());
		self::assertSame([4 => 2], $input->withoutRecurrence()->accessoryQuantities());
		self::assertSame([['attributeId' => 3, 'value' => 'AB-123']], $input->attributes);
		self::assertSame([['attributeId' => 3, 'value' => 'AB-123']], $input->withoutRecurrence()->attributes);
		self::assertSame([['attributeId' => 3, 'value' => 'AB-123']], $input->withAccessories([])->attributes);
		self::assertNull(ReservationInput::fromArray(self::VALID)->attributes);
	}

	public function testAccessoriesCanBeReplaced(): void {
		$input = ReservationInput::fromArray(self::VALID + ['recurrence' => ['type' => 'daily', 'count' => 2]]);

		$changed = $input->withAccessories([new AccessoryQuantity(3, 1)]);

		self::assertSame([], $input->accessoryQuantities());
		self::assertSame([3 => 1], $changed->accessoryQuantities());
		self::assertSame($input->recurrence, $changed->recurrence);
		self::assertSame($input->resourceIds, $changed->resourceIds);
	}

	public function testUtcDesignatorIsAccepted(): void {
		$input = ReservationInput::fromArray(['start' => '2027-01-11T09:00:00Z', 'end' => '2027-01-11T10:00:00Z'] + self::VALID);

		self::assertSame(1_799_658_000, $input->start->getTimestamp());
	}

	/**
	 * @return iterable<string, array{array<string, mixed>, list<array{string, string}>}>
	 */
	public static function invalidInputProvider(): iterable {
		yield 'nothing' => [[], [['resourceIds', 'required'], ['title', 'required'], ['start', 'required'], ['end', 'required']]];
		yield 'resource id not an integer' => [['resourceIds' => ['1']] + self::VALID, [['resourceIds.0', 'invalid_type']]];
		yield 'no time zone offset' => [['start' => '2027-01-11T10:00:00'] + self::VALID, [['start', 'invalid']]];
		yield 'end before start' => [['end' => '2027-01-11T09:00:00+01:00'] + self::VALID, [['end', ReservationInput::CODE_END_BEFORE_START]]];
		yield 'invalid recurrence' => [['recurrence' => ['type' => 'daily']] + self::VALID, [['recurrence', ReservationInput::CODE_INVALID_RECURRENCE]]];
		yield 'recurrence not an object' => [['recurrence' => 'weekly'] + self::VALID, [['recurrence', 'invalid_type']]];
		yield 'participant twice' => [['participants' => ['bob'], 'invitees' => ['bob']] + self::VALID, [['invitees.0', ReservationInput::CODE_DUPLICATE]]];
		yield 'empty participant' => [['participants' => ['']] + self::VALID, [['participants.0', 'invalid_type']]];
		yield 'invalid accessories' => [
			['accessories' => [['id' => 4, 'quantity' => 0], ['quantity' => 1], ['id' => 5, 'quantity' => 1], ['id' => 5, 'quantity' => 2]]] + self::VALID,
			[['accessories.0.quantity', 'out_of_range'], ['accessories.1.id', 'required'], ['accessories.3.id', ReservationInput::CODE_DUPLICATE]],
		];
		yield 'attributes not an object' => [['attributes' => 'x'] + self::VALID, [['attributes', 'invalid_type']]];
		yield 'invalid guest' => [['guests' => [['email' => 'not-an-email'], ['name' => 'No mail']]] + self::VALID, [['guests.0.email', ReservationInput::CODE_INVALID_EMAIL], ['guests.1.email', 'required']]];
	}

	/**
	 * @param array<string, mixed> $data
	 * @param list<array{string, string}> $expected
	 */
	#[DataProvider('invalidInputProvider')]
	public function testAllErrorsAreReported(array $data, array $expected): void {
		try {
			ReservationInput::fromArray($data);
			self::fail('Invalid input was accepted');
		} catch (ValidationException $e) {
			self::assertSame($expected, array_map(static fn (ValidationError $error): array => [$error->field, $error->code], $e->errors));
		}
	}
}
