<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Exception;

use RuntimeException;

/**
 * The request conflicts with the current state, e.g. deleting a schedule that still has resources.
 */
final class ConflictException extends RuntimeException {
}
