<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Service\Input;

use OCA\Interspace\Exception\ValidationError;
use OCA\Interspace\Exception\ValidationException;

/**
 * Reads typed values from untrusted request data and collects all validation errors.
 */
final class InputReader {
	public const CODE_REQUIRED = 'required';
	public const CODE_TYPE = 'invalid_type';
	public const CODE_LENGTH = 'invalid_length';
	public const CODE_RANGE = 'out_of_range';
	public const CODE_INVALID = 'invalid';

	/** @var list<ValidationError> */
	private array $errors = [];

	/**
	 * @param array<array-key, mixed> $data
	 */
	public function __construct(
		private readonly array $data,
		private readonly string $prefix = '',
	) {
	}

	public function requiredString(string $key, int $maxLength): string {
		$value = $this->data[$key] ?? null;
		if (!is_string($value) || trim($value) === '') {
			$this->error($key, self::CODE_REQUIRED, 'A non-empty text is required');
			return '';
		}
		$value = trim($value);
		if (mb_strlen($value) > $maxLength) {
			$this->error($key, self::CODE_LENGTH, "At most {$maxLength} characters are allowed");
		}
		return $value;
	}

	public function optionalString(string $key, ?int $maxLength = null): ?string {
		$value = $this->data[$key] ?? null;
		if ($value === null) {
			return null;
		}
		if (!is_string($value)) {
			$this->error($key, self::CODE_TYPE, 'Text expected');
			return null;
		}
		$value = trim($value);
		if ($maxLength !== null && mb_strlen($value) > $maxLength) {
			$this->error($key, self::CODE_LENGTH, "At most {$maxLength} characters are allowed");
		}
		return $value === '' ? null : $value;
	}

	public function requiredInt(string $key, int $min, int $max): int {
		if (($this->data[$key] ?? null) === null) {
			$this->error($key, self::CODE_REQUIRED, 'An integer is required');
			return $min;
		}
		return $this->optionalInt($key, $min, $max) ?? $min;
	}

	public function int(string $key, int $default, int $min, int $max): int {
		return $this->optionalInt($key, $min, $max) ?? $default;
	}

	public function optionalInt(string $key, int $min, int $max): ?int {
		$value = $this->data[$key] ?? null;
		if ($value === null) {
			return null;
		}
		if (!is_int($value)) {
			$this->error($key, self::CODE_TYPE, 'Integer expected');
			return null;
		}
		if ($value < $min || $value > $max) {
			$this->error($key, self::CODE_RANGE, "Must be between {$min} and {$max}");
			return null;
		}
		return $value;
	}

	/**
	 * Read an optional enum key such as "available"; returns null when the key is absent.
	 *
	 * @template T of \UnitEnum
	 * @param class-string<T> $enum an enum using KeyedEnum
	 * @return T|null
	 */
	public function optionalEnumKey(string $key, string $enum): ?\UnitEnum {
		$value = $this->optionalString($key);
		if ($value === null) {
			return null;
		}
		/** @var callable(string): (T|null) $fromKey */
		$fromKey = [$enum, 'fromKey'];
		$case = $fromKey($value);
		if ($case === null) {
			/** @var callable(): list<string> $keys */
			$keys = [$enum, 'keys'];
			$this->error($key, self::CODE_INVALID, 'Must be one of: ' . implode(', ', $keys()));
		}
		return $case;
	}

	/**
	 * Read a required enum key; reports "required" when absent and "invalid" when unknown.
	 *
	 * @template T of \UnitEnum
	 * @param class-string<T> $enum an enum using KeyedEnum
	 * @return T|null null if missing or invalid (an error has been recorded)
	 */
	public function requiredEnumKey(string $key, string $enum): ?\UnitEnum {
		if (($this->data[$key] ?? null) === null) {
			/** @var callable(): list<string> $keys */
			$keys = [$enum, 'keys'];
			$this->error($key, self::CODE_REQUIRED, 'Must be one of: ' . implode(', ', $keys()));
			return null;
		}
		return $this->optionalEnumKey($key, $enum);
	}

	/**
	 * Read a required ISO 8601 date-time with UTC offset, e.g. 2026-11-20T10:00:00+01:00 or …Z.
	 */
	public function requiredDateTime(string $key): ?\DateTimeImmutable {
		$value = $this->data[$key] ?? null;
		if (!is_string($value) || $value === '') {
			$this->error($key, self::CODE_REQUIRED, 'A date-time like 2026-11-20T10:00:00+01:00 is required');
			return null;
		}
		$parsed = \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $value);
		if ($parsed === false) {
			$this->error($key, self::CODE_INVALID, 'A date-time like 2026-11-20T10:00:00+01:00 is required');
			return null;
		}
		return $parsed;
	}

	/**
	 * @return list<int>
	 */
	public function intList(string $key, int $min, int $max): array {
		$values = [];
		foreach ($this->scalarList($key) as $index => $value) {
			if (!is_int($value) || $value < $min || $value > $max) {
				$this->error("{$key}.{$index}", self::CODE_TYPE, "Integer between {$min} and {$max} expected");
				continue;
			}
			$values[] = $value;
		}
		return $values;
	}

	/**
	 * @return list<string>
	 */
	public function stringList(string $key, int $maxLength): array {
		$values = [];
		foreach ($this->scalarList($key) as $index => $value) {
			if (!is_string($value) || trim($value) === '' || mb_strlen($value) > $maxLength) {
				$this->error("{$key}.{$index}", self::CODE_TYPE, "Non-empty text of at most {$maxLength} characters expected");
				continue;
			}
			$values[] = trim($value);
		}
		return $values;
	}

	/**
	 * @return array<array-key, mixed>|null the raw object, or null when absent
	 */
	public function optionalObject(string $key): ?array {
		$value = $this->data[$key] ?? null;
		if ($value === null) {
			return null;
		}
		if (!is_array($value)) {
			$this->error($key, self::CODE_TYPE, 'Object expected');
			return null;
		}
		return $value;
	}

	/**
	 * @return list<mixed>
	 */
	private function scalarList(string $key): array {
		$value = $this->data[$key] ?? [];
		if (!is_array($value) || !array_is_list($value)) {
			$this->error($key, self::CODE_TYPE, 'List expected');
			return [];
		}
		return $value;
	}

	public function bool(string $key, bool $default): bool {
		$value = $this->data[$key] ?? null;
		if ($value === null) {
			return $default;
		}
		if (!is_bool($value)) {
			$this->error($key, self::CODE_TYPE, 'Boolean expected');
			return $default;
		}
		return $value;
	}

	/**
	 * @return list<array<array-key, mixed>>
	 */
	public function listOfObjects(string $key): array {
		$value = $this->data[$key] ?? [];
		if (!is_array($value) || !array_is_list($value)) {
			$this->error($key, self::CODE_TYPE, 'List expected');
			return [];
		}
		$objects = [];
		foreach (array_keys($value) as $index) {
			if (!is_array($value[$index])) {
				$this->error("{$key}.{$index}", self::CODE_TYPE, 'Object expected');
				continue;
			}
			$objects[] = $value[$index];
		}
		return $objects;
	}

	public function error(string $key, string $code, string $message): void {
		$this->errors[] = new ValidationError($this->prefix . $key, $code, $message);
	}

	public function merge(self $nested): void {
		array_push($this->errors, ...$nested->errors);
	}

	public function hasErrors(): bool {
		return $this->errors !== [];
	}

	/**
	 * @throws ValidationException if any error was recorded
	 */
	public function throwIfInvalid(): void {
		if ($this->errors !== []) {
			throw new ValidationException($this->errors);
		}
	}
}
