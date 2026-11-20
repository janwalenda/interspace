<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller\Serializer;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\Interspace\ResponseDefinitions;
use OCA\Interspace\Service\BlackoutConflict;
use OCA\Interspace\Service\BlackoutPeriod;
use OCA\Interspace\Service\BlackoutResult;
use OCA\Interspace\Service\BlackoutSnapshot;

/**
 * Converts blackouts into their API representation. Times are ISO 8601 in UTC.
 *
 * @psalm-import-type InterspaceBlackout from ResponseDefinitions
 * @psalm-import-type InterspaceBlackoutPeriod from ResponseDefinitions
 * @psalm-import-type InterspaceBlackoutConflict from ResponseDefinitions
 * @psalm-import-type InterspaceBlackoutResult from ResponseDefinitions
 */
final class BlackoutSerializer {
	/**
	 * @return InterspaceBlackout
	 */
	public function blackout(BlackoutSnapshot $snapshot): array {
		$blackout = $snapshot->blackout;
		$recurrence = $blackout->getRecurrence();
		/** @var array<string, mixed>|null $recurrenceData */
		$recurrenceData = $recurrence === null ? null : json_decode($recurrence, true, flags: JSON_THROW_ON_ERROR);
		return [
			'id' => $blackout->getId(),
			'title' => $blackout->getTitle(),
			'scheduleId' => $blackout->getScheduleId(),
			'resourceIds' => $snapshot->resourceIds,
			'start' => self::time($blackout->getStartsAt()),
			'end' => self::time($blackout->getEndsAt()),
			'recurrence' => $recurrenceData,
			'occurrences' => $snapshot->occurrences,
		];
	}

	/**
	 * @return InterspaceBlackoutPeriod
	 */
	public function period(BlackoutPeriod $period): array {
		return [
			'blackoutId' => $period->blackoutId,
			'title' => $period->title,
			'resourceIds' => $period->resourceIds,
			'start' => self::time($period->start),
			'end' => self::time($period->end),
		];
	}

	/**
	 * @return InterspaceBlackoutConflict
	 */
	public function conflict(BlackoutConflict $conflict): array {
		return [
			'reservationId' => $conflict->reservationId,
			'seriesId' => $conflict->seriesId,
			'title' => $conflict->title,
			'owner' => $conflict->ownerUid,
			'start' => self::time($conflict->start),
			'end' => self::time($conflict->end),
			'resourceIds' => $conflict->resourceIds,
		];
	}

	/**
	 * @return InterspaceBlackoutResult
	 */
	public function result(BlackoutResult $result): array {
		return [
			'blackout' => $this->blackout($result->snapshot),
			'cancelled' => array_map($this->conflict(...), $result->cancelled),
			'kept' => array_map($this->conflict(...), $result->kept),
		];
	}

	private static function time(int $timestamp): string {
		return (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM);
	}
}
