<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Schedule;

use InvalidArgumentException;

/**
 * A slot or slot layout violates its invariants.
 */
final class InvalidSlotLayoutException extends InvalidArgumentException {
}
