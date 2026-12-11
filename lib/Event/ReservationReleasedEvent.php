<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Event;

/**
 * An occurrence was released because nobody checked in. Listeners for deletions get it as well,
 * as a ReservationDeletedEvent, if they are registered for this class too.
 */
final class ReservationReleasedEvent extends ReservationDeletedEvent {
}
