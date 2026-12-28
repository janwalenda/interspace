<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\AppInfo;

use OCA\Interspace\Calendar\CalendarProvider;
use OCA\Interspace\Calendar\RoomBackend;
use OCA\Interspace\Dashboard\UpcomingReservationsWidget;
use OCA\Interspace\Event\ReservationApprovedEvent;
use OCA\Interspace\Event\ReservationCheckedOutEvent;
use OCA\Interspace\Event\ReservationCreatedEvent;
use OCA\Interspace\Event\ReservationDeletedEvent;
use OCA\Interspace\Event\ReservationRejectedEvent;
use OCA\Interspace\Event\ReservationReleasedEvent;
use OCA\Interspace\Event\ReservationUpdatedEvent;
use OCA\Interspace\Listener\CalendarReplyListener;
use OCA\Interspace\Listener\GroupDeletedListener;
use OCA\Interspace\Listener\ReservationMailListener;
use OCA\Interspace\Listener\ReservationNotificationListener;
use OCA\Interspace\Listener\SabrePluginListener;
use OCA\Interspace\Listener\UserDeletedListener;
use OCA\Interspace\Listener\WaitlistListener;
use OCA\Interspace\Notification\Notifier;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;

/**
 * Entry point of the app, instantiated by Nextcloud during app loading.
 *
 * @psalm-api
 */
final class Application extends App implements IBootstrap {
	public const APP_ID = 'interspace';

	/**
	 * @param array<string, mixed> $urlParams
	 */
	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	#[\Override]
	public function register(IRegistrationContext $context): void {
		$context->registerCalendarRoomBackend(RoomBackend::class);
		$context->registerCalendarProvider(CalendarProvider::class);
		$context->registerDashboardWidget(UpcomingReservationsWidget::class);
		$context->registerNotifierService(Notifier::class);
		$context->registerEventListener(UserDeletedEvent::class, UserDeletedListener::class);
		$context->registerEventListener(GroupDeletedEvent::class, GroupDeletedListener::class);
		$context->registerEventListener(SabrePluginListener::EVENT, SabrePluginListener::class);
		foreach ([ReservationApprovedEvent::class, ReservationRejectedEvent::class, ReservationDeletedEvent::class, ReservationReleasedEvent::class] as $event) {
			$context->registerEventListener($event, CalendarReplyListener::class);
		}
		foreach ([
			ReservationCreatedEvent::class,
			ReservationUpdatedEvent::class,
			ReservationDeletedEvent::class,
			ReservationApprovedEvent::class,
			ReservationRejectedEvent::class,
			ReservationReleasedEvent::class,
		] as $event) {
			$context->registerEventListener($event, ReservationMailListener::class);
		}
		foreach ([
			ReservationCreatedEvent::class,
			ReservationUpdatedEvent::class,
			ReservationDeletedEvent::class,
			ReservationReleasedEvent::class,
			ReservationApprovedEvent::class,
			ReservationRejectedEvent::class,
		] as $event) {
			$context->registerEventListener($event, ReservationNotificationListener::class);
		}
		// Everything that can free a booked time; ReservationReleasedEvent is dispatched under its own class.
		foreach ([
			ReservationDeletedEvent::class,
			ReservationReleasedEvent::class,
			ReservationRejectedEvent::class,
			ReservationUpdatedEvent::class,
			ReservationCheckedOutEvent::class,
		] as $event) {
			$context->registerEventListener($event, WaitlistListener::class);
		}
	}

	#[\Override]
	public function boot(IBootContext $context): void {
	}
}
