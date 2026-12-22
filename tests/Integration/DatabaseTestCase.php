<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration;

use OCA\Interspace\Service\PermissionService;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * Runs every test in a transaction that is rolled back afterwards, so tests never see each other's data.
 * The per-request caches of shared services are reset as well, since the rollback bypasses them.
 */
abstract class DatabaseTestCase extends TestCase {
	protected IDBConnection $db;
	protected Fixtures $fixtures;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->db = Server::get(IDBConnection::class);
		$this->db->beginTransaction();
		Server::get(PermissionService::class)->forget();
		$this->fixtures = new Fixtures();
	}

	#[\Override]
	protected function tearDown(): void {
		$this->db->rollBack();
		Server::get(PermissionService::class)->forget();
		parent::tearDown();
	}
}
