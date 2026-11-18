<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Domain\Recurrence;

/**
 * How a reservation repeats. The string values are persisted in the series' recurrence JSON.
 */
enum RecurrenceType: string {
	case Daily = 'daily';
	case Weekly = 'weekly';
	/** Same day of the month, e.g. every 15th. */
	case MonthlyByDay = 'monthly_by_day';
	/** Same weekday occurrence, e.g. every second Tuesday. */
	case MonthlyByWeekday = 'monthly_by_weekday';
	case Yearly = 'yearly';
	/** Explicitly listed dates. */
	case Custom = 'custom';
}
