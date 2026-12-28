<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Dashboard;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Service\UpcomingReservation;
use OCA\Interspace\Service\UpcomingReservationService;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\IReloadableWidget;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * Dashboard widget with the user's next reservations.
 *
 * Items come from the widget API, so the dashboard renders them without a script of the app.
 */
final class UpcomingReservationsWidget implements IIconWidget, IButtonWidget, IReloadableWidget {
	public const ID = 'interspace-upcoming';
	private const ORDER = 20;
	private const RELOAD_SECONDS = 300;
	private const ICON = 'app-dark.svg';
	private const MAX_ITEMS = 25;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly IL10N $l,
		private readonly IURLGenerator $urlGenerator,
		private readonly IDateTimeFormatter $dateTimeFormatter,
		private readonly UpcomingReservationService $upcoming,
	) {
	}

	#[\Override]
	public function getId(): string {
		return self::ID;
	}

	#[\Override]
	public function getTitle(): string {
		return $this->l->t('Upcoming reservations');
	}

	#[\Override]
	public function getOrder(): int {
		return self::ORDER;
	}

	#[\Override]
	public function getIconClass(): string {
		return 'icon-calendar-dark';
	}

	#[\Override]
	public function getIconUrl(): string {
		return $this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, self::ICON));
	}

	#[\Override]
	public function getUrl(): ?string {
		return $this->appUrl();
	}

	#[\Override]
	public function load(): void {
		// Items are served by getItemsV2(); the dashboard needs no script.
	}

	/**
	 * Upcoming reservations are listed by start, not by creation, so $since is not used.
	 */
	#[\Override]
	public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems {
		$items = array_map(
			fn (UpcomingReservation $upcoming): WidgetItem => $this->item($upcoming),
			$this->upcoming->forUser($userId, max(1, min($limit, self::MAX_ITEMS))),
		);
		return new WidgetItems($items, $this->l->t('No upcoming reservations'));
	}

	#[\Override]
	public function getWidgetButtons(string $userId): array {
		return [new WidgetButton(WidgetButton::TYPE_MORE, $this->appUrl(), $this->l->t('Open Interspace'))];
	}

	#[\Override]
	public function getReloadInterval(): int {
		return self::RELOAD_SECONDS;
	}

	private function item(UpcomingReservation $upcoming): WidgetItem {
		$reservation = $upcoming->reservation;
		$details = [
			$this->dateTimeFormatter->formatDateTimeRelativeDay($reservation->getStartsAt(), 'medium', 'short', null, $this->l)
				. ' – ' . $this->dateTimeFormatter->formatTime($reservation->getEndsAt(), 'short', null, $this->l),
		];
		if ($upcoming->resourceNames !== []) {
			$details[] = implode(', ', $upcoming->resourceNames);
		}
		if ($upcoming->series->getReservationStatus() === ReservationStatus::Pending) {
			$details[] = $this->l->t('Waiting for approval');
		}
		return new WidgetItem(
			$upcoming->series->getTitle(),
			implode(' · ', $details),
			$this->appUrl(),
			$this->getIconUrl(),
			(string)$reservation->getId(),
		);
	}

	private function appUrl(): string {
		return $this->urlGenerator->linkToRouteAbsolute(Application::APP_ID . '.page.index');
	}
}
