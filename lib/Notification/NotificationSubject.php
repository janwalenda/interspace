<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Notification;

/**
 * The kinds of Nextcloud notifications Interspace sends, stored as the notification subject.
 */
enum NotificationSubject: string {
	/** A user was added to a reservation as participant or invitee. */
	case Invitation = 'invitation';
	/** A reservation waits for the approval of the notified administrator. */
	case ApprovalRequest = 'approval_request';
	/** An administrator approved the owner's reservation. */
	case Approved = 'approved';
	/** An administrator rejected the owner's reservation. */
	case Rejected = 'rejected';
}
