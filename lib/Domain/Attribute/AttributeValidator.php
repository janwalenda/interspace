<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Attribute;

use OCA\Interspace\Domain\Enum\AttributeType;

/**
 * Validates custom attribute values and converts them to their stored form: text as is, checkboxes
 * as "1", dates as YYYY-MM-DD. Empty values (null, "", false) are left out.
 *
 * Values of admin-only attributes are only checked for administrators; for everybody else the
 * caller keeps the stored values.
 */
final class AttributeValidator {
	public const CODE_REQUIRED = 'required';
	public const CODE_TYPE = 'invalid_type';
	public const CODE_LENGTH = 'invalid_length';
	public const CODE_LINE_BREAK = 'line_break';
	public const CODE_PATTERN = 'pattern_mismatch';
	public const CODE_OPTION = 'invalid_option';
	public const CODE_DATE = 'invalid_date';
	public const CODE_UNKNOWN = 'unknown_attribute';
	public const MAX_LENGTH = 4000;
	public const CHECKED = '1';
	private const DATE_FORMAT = 'Y-m-d';
	private const DELIMITER = '~';

	/**
	 * @param list<AttributeDefinition> $definitions all attributes of the entity
	 * @param array<array-key, mixed> $input submitted values keyed by attribute ID
	 * @param bool $isAdmin whether admin-only attributes are checked as well
	 */
	public function check(array $definitions, array $input, bool $isAdmin): AttributeCheck {
		$values = [];
		$errors = [];
		$known = [];
		foreach ($definitions as $definition) {
			$known[$definition->id] = true;
			if ($definition->adminOnly && !$isAdmin) {
				continue;
			}
			$value = $this->normalize($definition, $input[$definition->id] ?? null);
			$error = $value instanceof AttributeError ? $value : null;
			if ($value === null && $definition->required) {
				$error = new AttributeError($definition->id, self::CODE_REQUIRED, "{$definition->label} is required");
			}
			if ($error !== null) {
				$errors[] = $error;
			} elseif (is_string($value)) {
				$values[$definition->id] = $value;
			}
		}
		foreach (array_keys($input) as $id) {
			if (!is_int($id) || !isset($known[$id])) {
				$errors[] = new AttributeError(is_int($id) ? $id : 0, self::CODE_UNKNOWN, "Attribute {$id} does not exist");
			}
		}
		ksort($values);
		return new AttributeCheck($values, $errors);
	}

	/**
	 * Whether a regular expression (without delimiters) can be used for text attributes.
	 */
	public static function isValidPattern(string $pattern): bool {
		// preg_match() warns about broken expressions; only its result matters here.
		set_error_handler(static fn (): bool => true);
		try {
			return preg_match(self::regex($pattern), '') !== false;
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * @return string|AttributeError|null the stored form, an error, or null for an empty value
	 */
	private function normalize(AttributeDefinition $definition, mixed $raw): string|AttributeError|null {
		if ($raw === null || $raw === '' || ($raw === false && $definition->type === AttributeType::Checkbox)) {
			return null;
		}
		if ($definition->type === AttributeType::Checkbox) {
			return $raw === true ? self::CHECKED : self::error($definition, self::CODE_TYPE, 'true or false expected');
		}
		if (!is_string($raw)) {
			return self::error($definition, self::CODE_TYPE, 'text expected');
		}
		$value = trim($raw);
		if ($value === '') {
			return null;
		}
		return match ($definition->type) {
			AttributeType::Text, AttributeType::Multiline => self::text($definition, $value),
			AttributeType::Select => in_array($value, $definition->options, true) ? $value : self::error($definition, self::CODE_OPTION, 'not one of the options'),
			AttributeType::Date => self::isDate($value) ? $value : self::error($definition, self::CODE_DATE, 'a date like 2027-01-31 is expected'),
		};
	}

	private static function text(AttributeDefinition $definition, string $value): string|AttributeError {
		if (mb_strlen($value) > self::MAX_LENGTH) {
			return self::error($definition, self::CODE_LENGTH, 'at most ' . self::MAX_LENGTH . ' characters are allowed');
		}
		if ($definition->type === AttributeType::Text && preg_match('/[\r\n]/', $value) === 1) {
			return self::error($definition, self::CODE_LINE_BREAK, 'a single line is expected');
		}
		if ($definition->pattern !== null && preg_match(self::regex($definition->pattern), $value) !== 1) {
			return self::error($definition, self::CODE_PATTERN, 'the value does not have the expected format');
		}
		return $value;
	}

	private static function error(AttributeDefinition $definition, string $code, string $message): AttributeError {
		return new AttributeError($definition->id, $code, "{$definition->label}: {$message}");
	}

	private static function isDate(string $value): bool {
		$date = \DateTimeImmutable::createFromFormat('!' . self::DATE_FORMAT, $value);
		return $date !== false && $date->format(self::DATE_FORMAT) === $value;
	}

	/**
	 * @return non-empty-string
	 */
	private static function regex(string $pattern): string {
		return self::DELIMITER . str_replace(self::DELIMITER, '\\' . self::DELIMITER, $pattern) . self::DELIMITER . 'u';
	}
}
