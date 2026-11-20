<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Settings;

use OCA\Interspace\AppInfo\Application;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\Settings\IDelegatedSettings;

/**
 * Administration of schedules, resources, permissions and administrator groups.
 *
 * Nextcloud administrators can delegate this page to other groups. The API checks every change
 * against Interspace's own administrator roles.
 */
final class Admin implements IDelegatedSettings {
	public const TEMPLATE = 'admin';
	private const PRIORITY = 10;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly IL10N $l,
	) {
	}

	#[\Override]
	public function getForm(): TemplateResponse {
		return new TemplateResponse(Application::APP_ID, self::TEMPLATE, [], TemplateResponse::RENDER_AS_BLANK);
	}

	#[\Override]
	public function getSection(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getPriority(): int {
		return self::PRIORITY;
	}

	#[\Override]
	public function getName(): ?string {
		return $this->l->t('Interspace');
	}

	/**
	 * @return array<string, list<string>>
	 */
	#[\Override]
	public function getAuthorizedAppConfig(): array {
		return [];
	}
}
