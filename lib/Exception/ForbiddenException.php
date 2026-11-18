<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Exception;

use RuntimeException;

/**
 * The current user is not allowed to perform the action.
 */
final class ForbiddenException extends RuntimeException {
}
