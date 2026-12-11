<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Event;

/**
 * Somebody checked out early; the rest of the occurrence is free again.
 */
final class ReservationCheckedOutEvent extends ReservationEvent {
}
