<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Recurrence;

use InvalidArgumentException;

/**
 * A recurrence definition is malformed or would produce too many occurrences.
 */
final class InvalidRecurrenceException extends InvalidArgumentException {
}
