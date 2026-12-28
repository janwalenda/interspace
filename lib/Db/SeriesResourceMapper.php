<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Db;

use OCP\DB\Exception;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<SeriesResource>
 */
final class SeriesResourceMapper extends BaseMapper {
	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Table::SERIES_RESOURCES, SeriesResource::class);
	}

	/**
	 * @return list<SeriesResource>
	 * @throws Exception
	 */
	public function findBySeries(int $seriesId): array {
		return $this->findWhereInt('series_id', $seriesId, 'resource_id');
	}

	/**
	 * @param list<int> $seriesIds
	 * @return list<SeriesResource>
	 * @throws Exception
	 */
	public function findBySeriesIds(array $seriesIds): array {
		return $this->findWhereIntIn('series_id', $seriesIds, 'resource_id');
	}

	/**
	 * Whether any reservation series (in any status) books the resource.
	 *
	 * @throws Exception
	 */
	public function existsForResource(int $resourceId): bool {
		return $this->existsWhereInt('resource_id', $resourceId);
	}

	/**
	 * @throws Exception
	 */
	public function deleteBySeries(int $seriesId): int {
		return $this->deleteWhereInt('series_id', $seriesId);
	}
}
