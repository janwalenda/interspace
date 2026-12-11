<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Enum;

/**
 * Kinds of notification mails. Users can opt out of each kind separately.
 */
enum MailType: int {
	use KeyedEnum;

	/** Confirmation (or request receipt) for the owner of a new reservation. */
	case Created = 1;
	/** Participants, invitees and guests of a new reservation. */
	case Invitation = 2;
	/** Administrators of a resource when a reservation waits for their approval. */
	case ApprovalRequest = 3;
	case Updated = 4;
	case Deleted = 5;
	case Approved = 6;
	case Rejected = 7;
	/** Everybody involved, shortly before a reservation starts. */
	case ReminderStart = 8;
	/** Everybody involved, shortly before a reservation ends. */
	case ReminderEnd = 9;
	/** Everybody involved, when an occurrence was released because nobody checked in. */
	case Released = 10;
	/** A user on the waitlist, when the time they wait for is free again. */
	case WaitlistAvailable = 11;
}
