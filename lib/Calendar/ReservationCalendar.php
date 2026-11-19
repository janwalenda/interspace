<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar;

use DateTimeInterface;
use OCP\Calendar\ICalendar;
use OCP\Constants;
use Sabre\VObject\Property;

/**
 * A read-only calendar that Nextcloud shows in calendar homes (users and room principals).
 *
 * Nextcloud's app calendar wrapper uses search() to list, find and filter events, and turns the
 * returned VEVENT components into CalDAV objects. Results are limited to the CalendarData window.
 *
 * @psalm-import-type CalendarSearchOptions from ICalendar
 */
final class ReservationCalendar implements ICalendar {
	private const DEFAULT_SEARCH_PROPERTIES = ['SUMMARY', 'DESCRIPTION', 'LOCATION'];
	private const COMPONENT = 'VEVENT';

	public function __construct(
		private readonly string $uri,
		private readonly string $displayName,
		private readonly ?string $color,
		private readonly CalendarSource $source,
		private readonly CalendarData $data,
		private readonly IcsBuilder $ics,
	) {
	}

	#[\Override]
	public function getKey(): string {
		return 'interspace-' . $this->uri;
	}

	#[\Override]
	public function getUri(): string {
		return $this->uri;
	}

	#[\Override]
	public function getDisplayName(): ?string {
		return $this->displayName;
	}

	#[\Override]
	public function getDisplayColor(): ?string {
		return $this->color;
	}

	/**
	 * @param array<array-key, mixed> $searchProperties
	 * @param CalendarSearchOptions $options supports 'timerange' (start/end), 'uid' and 'types'
	 * @return list<AppCalendarEvent> ordered by start
	 */
	#[\Override]
	public function search(string $pattern, array $searchProperties = [], array $options = [], ?int $limit = null, ?int $offset = null): array {
		if (isset($options['types']) && !in_array(self::COMPONENT, $options['types'], true)) {
			return [];
		}
		[$from, $to] = $this->range($options['timerange'] ?? []);
		$snapshots = $this->source->snapshots($from, $to);
		$events = $this->ics->events($snapshots, $this->data->resourceNames($snapshots));

		$uid = $options['uid'] ?? null;
		if ($uid !== null) {
			$events = array_filter($events, static fn (AppCalendarEvent $e): bool => self::value($e, 'UID') === $uid);
		}
		if ($pattern !== '') {
			$properties = array_values(array_filter($searchProperties, is_string(...)));
			$events = array_filter($events, fn (AppCalendarEvent $e): bool => $this->matches($e, $pattern, $properties === [] ? self::DEFAULT_SEARCH_PROPERTIES : $properties));
		}
		$events = array_values($events);
		usort($events, static fn (AppCalendarEvent $a, AppCalendarEvent $b): int => self::value($a, 'DTSTART') <=> self::value($b, 'DTSTART'));
		return array_slice($events, $offset ?? 0, $limit);
	}

	#[\Override]
	public function getPermissions(): int {
		return Constants::PERMISSION_READ;
	}

	#[\Override]
	public function isDeleted(): bool {
		return false;
	}

	/**
	 * @param list<string> $properties
	 */
	private function matches(AppCalendarEvent $event, string $pattern, array $properties): bool {
		foreach ($properties as $property) {
			if ($property === 'UID' ? self::value($event, 'UID') === $pattern : mb_stripos(self::value($event, $property) ?? '', $pattern) !== false) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The requested time range, clipped to the CalendarData window.
	 *
	 * @param array{start?: DateTimeInterface, end?: DateTimeInterface} $timeRange
	 * @return array{int, int}
	 */
	private function range(array $timeRange): array {
		[$from, $to] = $this->data->window();
		return [
			isset($timeRange['start']) ? max($from, $timeRange['start']->getTimestamp()) : $from,
			isset($timeRange['end']) ? min($to, $timeRange['end']->getTimestamp()) : $to,
		];
	}

	private static function value(AppCalendarEvent $event, string $name): ?string {
		$properties = array_values(array_filter($event->select($name), static fn (mixed $node): bool => $node instanceof Property));
		$first = $properties[0] ?? null;
		return $first instanceof Property ? (string)$first : null;
	}
}
