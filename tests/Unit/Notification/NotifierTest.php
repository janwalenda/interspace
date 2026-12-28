<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Notification;

use OCA\Interspace\Notification\NotificationSubject;
use OCA\Interspace\Notification\Notifier;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\UnknownNotificationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Notifier::class)]
#[UsesClass(NotificationSubject::class)]
final class NotifierTest extends TestCase {
	private const APP_URL = 'https://cloud.example/apps/interspace/';
	private const ICON_URL = 'https://cloud.example/apps/interspace/img/app-dark.svg';

	private Notifier $notifier;
	private PreparedNotification $prepared;
	/** @var list<string> languages requested from the l10n factory */
	private array $languages = [];

	#[\Override]
	protected function setUp(): void {
		$l = $this->createStub(IL10N::class);
		$l->method('t')->willReturnCallback(
			/** @param list<string> $parameters */
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters),
		);
		$factory = $this->createStub(IFactory::class);
		$factory->method('get')->willReturnCallback(function (string $app, ?string $language = null) use ($l): IL10N {
			$this->languages[] = $language ?? '';
			return $l;
		});
		$urls = $this->createStub(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnMap([['interspace.page.index', [], self::APP_URL]]);
		$urls->method('imagePath')->willReturnMap([['interspace', 'app-dark.svg', '/apps/interspace/img/app-dark.svg']]);
		$urls->method('getAbsoluteURL')->willReturnMap([['/apps/interspace/img/app-dark.svg', self::ICON_URL]]);
		$users = $this->createStub(IUserManager::class);
		$users->method('getDisplayName')->willReturnMap([['facility', 'Facility Team'], ['alice', 'Alice'], ['gone', null]]);

		$this->notifier = new Notifier($factory, $urls, $users);
		$this->prepared = new PreparedNotification();
	}

	/**
	 * A notification that records what the notifier sets in $this->prepared.
	 *
	 * @param array<array-key, mixed> $parameters
	 */
	private function notification(string $app, string $subject, array $parameters, string $objectId): INotification {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn($app);
		$notification->method('getSubject')->willReturn($subject);
		$notification->method('getSubjectParameters')->willReturn($parameters);
		$notification->method('getObjectId')->willReturn($objectId);
		$prepared = $this->prepared;
		$notification->method('setRichSubject')->willReturnCallback(function (string $text, array $richParameters = []) use ($prepared, $notification): INotification {
			$prepared->richSubject = $text;
			$prepared->richSubjectParameters = $richParameters;
			return $notification;
		});
		$notification->method('setParsedSubject')->willReturnCallback(function (string $text) use ($prepared, $notification): INotification {
			$prepared->parsedSubject = $text;
			return $notification;
		});
		$notification->method('setParsedMessage')->willReturnCallback(function (string $text) use ($prepared, $notification): INotification {
			$prepared->parsedMessage = $text;
			return $notification;
		});
		$notification->method('setLink')->willReturnCallback(function (string $link) use ($prepared, $notification): INotification {
			$prepared->link = $link;
			return $notification;
		});
		$notification->method('setIcon')->willReturnCallback(function (string $icon) use ($prepared, $notification): INotification {
			$prepared->icon = $icon;
			return $notification;
		});
		return $notification;
	}

	public function testIdentifiesTheApp(): void {
		self::assertSame('interspace', $this->notifier->getID());
		self::assertSame('Interspace', $this->notifier->getName());
	}

	/**
	 * @return iterable<string, array{NotificationSubject, string, string, string}>
	 */
	public static function subjects(): iterable {
		yield 'invitation' => [NotificationSubject::Invitation, 'alice', '{user} invited you to {reservation}', 'Alice invited you to Team sync'];
		yield 'approval request' => [NotificationSubject::ApprovalRequest, 'alice', '{user} requested {reservation}, which needs your approval', 'Alice requested Team sync, which needs your approval'];
		yield 'approved' => [NotificationSubject::Approved, 'facility', '{user} approved your reservation {reservation}', 'Facility Team approved your reservation Team sync'];
		yield 'rejected' => [NotificationSubject::Rejected, 'facility', '{user} rejected your reservation {reservation}', 'Facility Team rejected your reservation Team sync'];
	}

	#[DataProvider('subjects')]
	public function testRendersEachSubjectInTheRecipientsLanguage(NotificationSubject $subject, string $actor, string $richSubject, string $parsedSubject): void {
		$notification = $this->notification('interspace', $subject->value, ['title' => 'Team sync', 'actor' => $actor], '42');

		$prepared = $this->notifier->prepare($notification, 'de');

		self::assertSame($notification, $prepared);
		self::assertSame(['de'], $this->languages);
		self::assertSame($richSubject, $this->prepared->richSubject);
		self::assertSame([
			'reservation' => ['type' => 'highlight', 'id' => '42', 'name' => 'Team sync'],
			'user' => ['type' => 'user', 'id' => $actor, 'name' => $actor === 'alice' ? 'Alice' : 'Facility Team'],
		], $this->prepared->richSubjectParameters);
		self::assertSame($parsedSubject, $this->prepared->parsedSubject);
		self::assertNull($this->prepared->parsedMessage);
		self::assertSame(self::APP_URL, $this->prepared->link);
		self::assertSame(self::ICON_URL, $this->prepared->icon);
	}

	public function testRejectionShowsTheReason(): void {
		$notification = $this->notification('interspace', 'rejected', ['title' => 'Team sync', 'actor' => 'facility', 'reason' => 'Board meeting'], '42');

		$this->notifier->prepare($notification, 'en');

		self::assertSame('Reason: Board meeting', $this->prepared->parsedMessage);
	}

	public function testRejectionWithoutReasonHasNoMessage(): void {
		$notification = $this->notification('interspace', 'rejected', ['title' => 'Team sync', 'actor' => 'facility', 'reason' => ''], '42');

		$this->notifier->prepare($notification, 'en');

		self::assertNull($this->prepared->parsedMessage);
	}

	public function testFallsBackToTheUserIdOfADeletedActor(): void {
		$notification = $this->notification('interspace', 'invitation', ['title' => 'Team sync', 'actor' => 'gone'], '42');

		$this->notifier->prepare($notification, 'en');

		self::assertSame('gone invited you to Team sync', $this->prepared->parsedSubject);
		self::assertSame(['type' => 'user', 'id' => 'gone', 'name' => 'gone'], $this->prepared->richSubjectParameters['user'] ?? null);
	}

	public function testToleratesMalformedParameters(): void {
		$notification = $this->notification('interspace', 'invitation', ['title' => 7, 'actor' => ['x']], '42');

		$this->notifier->prepare($notification, 'en');

		self::assertSame(' invited you to ', $this->prepared->parsedSubject);
	}

	public function testRefusesNotificationsOfOtherApps(): void {
		$this->expectException(UnknownNotificationException::class);
		$this->notifier->prepare($this->notification('files', 'invitation', [], '1'), 'en');
	}

	public function testRefusesUnknownSubjects(): void {
		$this->expectException(UnknownNotificationException::class);
		$this->notifier->prepare($this->notification('interspace', 'something_else', [], '1'), 'en');
	}
}

/**
 * What the notifier set on a notification.
 */
final class PreparedNotification {
	public ?string $richSubject = null;
	/** @var array<array-key, mixed> */
	public array $richSubjectParameters = [];
	public ?string $parsedSubject = null;
	public ?string $parsedMessage = null;
	public ?string $link = null;
	public ?string $icon = null;
}
