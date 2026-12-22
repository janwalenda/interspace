<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration;

use OCA\Interspace\Db\Area;
use OCA\Interspace\Db\AreaMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Db\ReservationMapper;
use OCA\Interspace\Db\ReservationSeries;
use OCA\Interspace\Db\ReservationSeriesMapper;
use OCA\Interspace\Db\Schedule;
use OCA\Interspace\Db\ScheduleMapper;
use OCA\Interspace\Db\SeriesResource;
use OCA\Interspace\Db\SeriesResourceMapper;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use OCP\Server;

/**
 * Persists minimal valid entities for integration tests.
 */
final class Fixtures {
	public const NOW = 1_795_000_000;

	private int $sequence = 0;

	public function area(string $name, ?Area $parent = null): Area {
		$area = new Area();
		$area->setName($name);
		$area->setParentId($parent?->getId());
		$area->setCreatedAt(self::NOW);
		$area->setUpdatedAt(self::NOW);
		return Server::get(AreaMapper::class)->insert($area);
	}

	public function schedule(string $name = 'Main building', ?Area $area = null): Schedule {
		$schedule = new Schedule();
		$schedule->setAreaId($area?->getId());
		$schedule->setName($name);
		$schedule->setTimezone('Europe/Berlin');
		$schedule->setCreatedAt(self::NOW);
		$schedule->setUpdatedAt(self::NOW);
		return Server::get(ScheduleMapper::class)->insert($schedule);
	}

	public function resource(Schedule $schedule, string $name = 'Room', ResourceStatus $status = ResourceStatus::Available): BookableResource {
		$resource = new BookableResource();
		$resource->setScheduleId($schedule->getId());
		$resource->setName($name);
		$resource->setResourceStatus($status);
		$resource->setCreatedAt(self::NOW);
		$resource->setUpdatedAt(self::NOW);
		return Server::get(BookableResourceMapper::class)->insert($resource);
	}

	/**
	 * Creates a series booking the given resources with one reservation per [start, end) pair.
	 *
	 * @param list<BookableResource> $resources
	 * @param list<array{int, int}> $intervals
	 */
	public function series(array $resources, array $intervals, ReservationStatus $status = ReservationStatus::Approved): ReservationSeries {
		$series = new ReservationSeries();
		$series->setReference('TEST-' . (++$this->sequence) . '-' . bin2hex(random_bytes(4)));
		$series->setOwnerUid('alice');
		$series->setTitle('Meeting');
		$series->setReservationStatus($status);
		$series->setCreatedAt(self::NOW);
		$series->setUpdatedAt(self::NOW);
		$series = Server::get(ReservationSeriesMapper::class)->insert($series);

		foreach ($resources as $resource) {
			$link = new SeriesResource();
			$link->setSeriesId($series->getId());
			$link->setResourceId($resource->getId());
			Server::get(SeriesResourceMapper::class)->insert($link);
		}
		foreach ($intervals as [$start, $end]) {
			$reservation = new Reservation();
			$reservation->setSeriesId($series->getId());
			$reservation->setStartsAt($start);
			$reservation->setEndsAt($end);
			Server::get(ReservationMapper::class)->insert($reservation);
		}
		return $series;
	}
}
