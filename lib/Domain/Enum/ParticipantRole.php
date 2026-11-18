<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * Role of a person in a reservation series besides the owner.
 */
enum ParticipantRole: int {
	use KeyedEnum;

	/** Nextcloud user who takes part. */
	case Participant = 1;
	/** Nextcloud user who was invited and has not answered yet. */
	case Invitee = 2;
	/** External person identified by email address. */
	case Guest = 3;
}
