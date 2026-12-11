<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Mail;

use DateTimeZone;
use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Calendar\IcsBuilder;
use OCA\Interspace\Calendar\Scheduling\DeclineReason;
use OCA\Interspace\Db\AccessoryMapper;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\BookableResourceMapper;
use OCA\Interspace\Db\Schedule;
use OCA\Interspace\Db\SeriesAccessory;
use OCA\Interspace\Domain\Enum\MailType;
use OCA\Interspace\Domain\Enum\ParticipantRole;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Domain\Reminder\ReminderKind;
use OCA\Interspace\Service\NotificationPreferences;
use OCA\Interspace\Service\PermissionService;
use OCA\Interspace\Service\ScheduleService;
use OCA\Interspace\Service\SeriesSnapshot;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends reservation notifications through Nextcloud's mailer (system SMTP).
 *
 * Who receives what:
 * - created: the owner a confirmation; participants, invitees and guests an invitation;
 *   administrators an approval request if the reservation is pending
 * - updated, deleted, approved: everybody involved except the person who made the change
 * - rejected: the owner, with the reason
 * - calendar declined: the organizer of a Calendar app event whose room invitation was declined
 * - released: everybody involved, when nobody checked in
 * - waitlist available: a user on the waitlist, when the time they wait for is free again
 *
 * Users can opt out per mail type. Failures are logged and never interrupt the booking.
 */
final class ReservationMailer {
	private const TEMPLATE_PREFIX = 'interspace.';
	private const ICS_FILENAME = 'reservation.ics';
	private const DATE_FORMAT = 'long';
	private const TIME_FORMAT = 'short';
	private const SECONDS_PER_DAY = 86_400;

	/**
	 * @psalm-api instantiated by the Nextcloud DI container
	 */
	public function __construct(
		private readonly IMailer $mailer,
		private readonly IFactory $l10nFactory,
		private readonly IDateTimeFormatter $dateTimeFormatter,
		private readonly IURLGenerator $urlGenerator,
		private readonly IUserManager $userManager,
		private readonly BookableResourceMapper $resources,
		private readonly AccessoryMapper $accessories,
		private readonly ScheduleService $schedules,
		private readonly PermissionService $permissions,
		private readonly NotificationPreferences $preferences,
		private readonly IcsBuilder $ics,
		private readonly DeclineTexts $declineTexts,
		private readonly LoggerInterface $logger,
	) {
	}

	public function created(SeriesSnapshot $snapshot, string $actorUid): void {
		$this->send(MailType::Created, $snapshot, $actorUid, $this->owner($snapshot));
		$this->send(MailType::Invitation, $snapshot, $actorUid, $this->without($actorUid, $this->people($snapshot)));
		if ($snapshot->series->getReservationStatus() === ReservationStatus::Pending) {
			$this->send(MailType::ApprovalRequest, $snapshot, $actorUid, $this->without($actorUid, $this->admins($snapshot)));
		}
	}

	public function updated(SeriesSnapshot $snapshot, string $actorUid): void {
		$this->send(MailType::Updated, $snapshot, $actorUid, $this->without($actorUid, $this->involved($snapshot)));
		if ($snapshot->series->getReservationStatus() === ReservationStatus::Pending) {
			$this->send(MailType::ApprovalRequest, $snapshot, $actorUid, $this->without($actorUid, $this->admins($snapshot)));
		}
	}

	public function deleted(SeriesSnapshot $snapshot, string $actorUid): void {
		$this->send(MailType::Deleted, $snapshot, $actorUid, $this->without($actorUid, $this->involved($snapshot)));
	}

	public function approved(SeriesSnapshot $snapshot, string $actorUid): void {
		$this->send(MailType::Approved, $snapshot, $actorUid, $this->without($actorUid, $this->involved($snapshot)));
	}

	public function rejected(SeriesSnapshot $snapshot, string $actorUid, ?string $reason): void {
		$this->send(MailType::Rejected, $snapshot, $actorUid, $this->without($actorUid, $this->owner($snapshot)), $reason);
	}

	/**
	 * Tell everybody involved that an occurrence was released because nobody checked in.
	 */
	public function released(SeriesSnapshot $snapshot): void {
		$this->send(MailType::Released, $snapshot, '', $this->involved($snapshot));
	}

	/**
	 * Remind everybody involved that an occurrence starts or ends soon.
	 *
	 * @param SeriesSnapshot $snapshot the series with only the occurrence to remind of
	 */
	public function reminder(SeriesSnapshot $snapshot, ReminderKind $kind): void {
		$this->send($kind === ReminderKind::Start ? MailType::ReminderStart : MailType::ReminderEnd, $snapshot, '', $this->involved($snapshot));
	}

	/**
	 * Tell a user on the waitlist that the time they wait for can be booked again.
	 *
	 * @param int $start UTC Unix timestamp
	 * @param int $end UTC Unix timestamp
	 */
	public function waitlistAvailable(IUser $user, BookableResource $resource, int $start, int $end): void {
		$recipient = $this->userRecipient($user);
		if ($recipient === null || !$this->preferences->isEnabled($user, MailType::WaitlistAvailable)) {
			return;
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $this->l10nFactory->getUserLanguage($user));
		try {
			$subject = $l->t('Free again: %s', [$resource->getName()]);
			$template = $this->mailer->createEMailTemplate(self::TEMPLATE_PREFIX . MailType::WaitlistAvailable->key(), ['resource' => $resource->getName()]);
			$template->setSubject($subject);
			$template->addHeader();
			$template->addHeading($subject);
			$template->addBodyText($l->t('The time you are waiting for is free again. Book it before somebody else does.'));
			$template->addBodyListItem($resource->getName(), $l->t('Resources'));
			$template->addBodyListItem($this->range($start, $end, $this->timeZone([$resource]), $l), $l->t('When'));
			$template->addBodyButton($l->t('Open Interspace'), $this->urlGenerator->linkToRouteAbsolute(Application::APP_ID . '.page.index'));
			$template->addFooter();

			$message = $this->mailer->createMessage();
			$message->setTo([$recipient->email => $recipient->name ?? $recipient->email]);
			$message->useTemplate($template);
			$this->mailer->send($message);
		} catch (Throwable $e) {
			$this->logger->error('Could not send Interspace notification', ['app' => Application::APP_ID, 'type' => MailType::WaitlistAvailable->key(), 'exception' => $e]);
		}
	}

	/**
	 * Tell the organizer of a Calendar app event why the room declined the invitation.
	 *
	 * @param list<DeclineReason> $reasons
	 */
	public function calendarDeclined(IUser $organizer, string $title, string $resourceName, array $reasons): void {
		$recipient = $this->userRecipient($organizer);
		if ($recipient === null) {
			return;
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $this->l10nFactory->getUserLanguage($organizer));
		try {
			$subject = $l->t('Room declined: %s', [$title]);
			$template = $this->mailer->createEMailTemplate(self::TEMPLATE_PREFIX . 'calendar_declined', ['title' => $title]);
			$template->setSubject($subject);
			$template->addHeader();
			$template->addHeading($subject);
			$template->addBodyText($l->t('%s was not booked for your calendar event, so the room declined the invitation.', [$resourceName]));
			foreach ($reasons as $reason) {
				$date = $reason->occurrenceStart === null
					? null
					: $this->dateTimeFormatter->formatDateTime($reason->occurrenceStart->getTimestamp(), self::DATE_FORMAT, self::TIME_FORMAT, $reason->occurrenceStart->getTimezone(), $l);
				// The date of the affected occurrence goes into the meta line; without one, no empty "()" in the text part.
				$template->addBodyListItem($this->declineTexts->text($l, $reason, $resourceName), $date ?? '', '', '', $date ?? false);
			}
			$template->addBodyText($l->t('Change the event in your calendar or choose another room.'));
			$template->addBodyButton($l->t('Open Interspace'), $this->urlGenerator->linkToRouteAbsolute(Application::APP_ID . '.page.index'));
			$template->addFooter();

			$message = $this->mailer->createMessage();
			$message->setTo([$recipient->email => $recipient->name ?? $recipient->email]);
			$message->useTemplate($template);
			$this->mailer->send($message);
		} catch (Throwable $e) {
			$this->logger->error('Could not send Interspace notification', ['app' => Application::APP_ID, 'type' => 'calendar_declined', 'exception' => $e]);
		}
	}

	/**
	 * @param list<MailRecipient> $recipients
	 */
	private function send(MailType $type, SeriesSnapshot $snapshot, string $actorUid, array $recipients, ?string $reason = null): void {
		if ($recipients === [] || $snapshot->reservations === []) {
			return;
		}
		$resources = $this->resources->findByIds($snapshot->resourceIds);
		$timeZone = $this->timeZone($resources);
		$ics = $this->icsFor($type, $snapshot, $resources);
		$accessories = $this->accessoryList($snapshot);

		foreach ($recipients as $recipient) {
			if ($recipient->user !== null && !$this->preferences->isEnabled($recipient->user, $type)) {
				continue;
			}
			try {
				$this->sendOne($type, $snapshot, $actorUid, $recipient, $resources, $accessories, $timeZone, $ics, $reason);
			} catch (Throwable $e) {
				$this->logger->error('Could not send Interspace notification', [
					'app' => Application::APP_ID,
					'type' => $type->key(),
					'series' => $snapshot->series->getReference(),
					'exception' => $e,
				]);
			}
		}
	}

	/**
	 * Booked accessories such as "2 × Projector", or null if there are none.
	 */
	private function accessoryList(SeriesSnapshot $snapshot): ?string {
		if ($snapshot->accessories === []) {
			return null;
		}
		$names = [];
		foreach ($this->accessories->findByIds(array_map(static fn (SeriesAccessory $a): int => $a->getAccessoryId(), $snapshot->accessories)) as $accessory) {
			$names[$accessory->getId()] = $accessory->getName();
		}
		$items = [];
		foreach ($snapshot->accessories as $booked) {
			$name = $names[$booked->getAccessoryId()] ?? null;
			if ($name !== null) {
				$items[] = "{$booked->getQuantity()} × {$name}";
			}
		}
		return $items === [] ? null : implode(', ', $items);
	}

	/**
	 * @param list<BookableResource> $resources
	 * @param string|null $accessories booked accessories, see accessoryList()
	 */
	private function sendOne(MailType $type, SeriesSnapshot $snapshot, string $actorUid, MailRecipient $recipient, array $resources, ?string $accessories, DateTimeZone $timeZone, ?string $ics, ?string $reason): void {
		$l = $this->l10nFactory->get(Application::APP_ID, $recipient->user === null
			? $this->l10nFactory->findGenericLanguage(Application::APP_ID)
			: $this->l10nFactory->getUserLanguage($recipient->user));
		$series = $snapshot->series;
		$title = $series->getTitle();
		[$subject, $intro] = $this->texts($type, $l, $snapshot, $title, $actorUid);

		$template = $this->mailer->createEMailTemplate(self::TEMPLATE_PREFIX . $type->key(), ['title' => $title, 'reference' => $series->getReference()]);
		$template->setSubject($subject);
		$template->addHeader();
		$template->addHeading($subject);
		$template->addBodyText($intro);
		$template->addBodyListItem(implode(', ', array_map(static fn (BookableResource $r): string => $r->getName(), $resources)), $l->t('Resources'));
		if ($accessories !== null) {
			$template->addBodyListItem($accessories, $l->t('Accessories'));
		}
		$template->addBodyListItem($this->when($snapshot, $timeZone, $l), $l->t('When'));
		$description = $series->getDescription();
		if ($description !== null) {
			$template->addBodyListItem($description, $l->t('Description'));
		}
		if ($reason !== null) {
			$template->addBodyListItem($reason, $l->t('Reason'));
		}
		$template->addBodyListItem($series->getReference(), $l->t('Reference'));
		$template->addBodyButton($l->t('Open Interspace'), $this->urlGenerator->linkToRouteAbsolute(Application::APP_ID . '.page.index'));
		$template->addFooter();

		$message = $this->mailer->createMessage();
		$message->setTo([$recipient->email => $recipient->name ?? $recipient->email]);
		$message->useTemplate($template);
		if ($ics !== null) {
			$message->attach($this->mailer->createAttachment($ics, self::ICS_FILENAME, IcsBuilder::CONTENT_TYPE));
		}
		$failed = $this->mailer->send($message);
		if ($failed !== []) {
			$this->logger->warning('Interspace notification was not accepted for some recipients', ['app' => Application::APP_ID, 'type' => $type->key(), 'failed' => $failed]);
		}
	}

	/**
	 * @return array{string, string} subject and introduction
	 */
	private function texts(MailType $type, IL10N $l, SeriesSnapshot $snapshot, string $title, string $actorUid): array {
		$actor = $this->displayName($actorUid);
		$owner = $this->displayName($snapshot->series->getOwnerUid());
		$pending = $snapshot->series->getReservationStatus() === ReservationStatus::Pending;
		return match ($type) {
			MailType::Created => $pending
				? [$l->t('Reservation requested: %s', [$title]), $l->t('Your reservation is waiting for approval by an administrator.')]
				: [$l->t('Reservation confirmed: %s', [$title]), $l->t('Your reservation has been booked.')],
			MailType::Invitation => [$l->t('Invitation: %s', [$title]), $l->t('%s invited you to a reservation.', [$owner])],
			MailType::ApprovalRequest => [$l->t('Approval needed: %s', [$title]), $l->t('%s requested a reservation that needs your approval.', [$owner])],
			MailType::Updated => [$l->t('Reservation changed: %s', [$title]), $l->t('%s changed a reservation.', [$actor])],
			MailType::Deleted => [$l->t('Reservation cancelled: %s', [$title]), $l->t('%s cancelled a reservation.', [$actor])],
			MailType::Approved => [$l->t('Reservation approved: %s', [$title]), $l->t('%s approved the reservation.', [$actor])],
			MailType::Rejected => [$l->t('Reservation rejected: %s', [$title]), $l->t('%s rejected the reservation.', [$actor])],
			MailType::ReminderStart => [$l->t('Reminder: %s', [$title]), $l->t('The reservation starts soon.')],
			MailType::ReminderEnd => [$l->t('Reminder: %s ends soon', [$title]), $l->t('The reservation ends soon.')],
			MailType::Released => [$l->t('Reservation released: %s', [$title]), $l->t('Nobody checked in, so the reservation was released and others can book the time.')],
			// Not about a reservation, see waitlistAvailable().
			MailType::WaitlistAvailable => throw new \LogicException('Waitlist mails are not sent for reservations'),
		};
	}

	private function when(SeriesSnapshot $snapshot, DateTimeZone $timeZone, IL10N $l): string {
		$first = $snapshot->reservations[0];
		$when = $this->range($first->getStartsAt(), $first->getEndsAt(), $timeZone, $l);
		$more = count($snapshot->reservations) - 1;
		if ($more > 0) {
			$when .= ' ' . $l->n('(and %n more occurrence)', '(and %n more occurrences)', $more);
		}
		return $when;
	}

	/**
	 * A time range like "January 11, 2027, 10:00 – 11:00", with the end date only if it differs.
	 */
	private function range(int $start, int $end, DateTimeZone $timeZone, IL10N $l): string {
		$sameDay = $this->dateTimeFormatter->formatDate($start, self::DATE_FORMAT, $timeZone, $l) === $this->dateTimeFormatter->formatDate($end - 1, self::DATE_FORMAT, $timeZone, $l)
			&& $end - $start < self::SECONDS_PER_DAY;
		return $this->dateTimeFormatter->formatDateTime($start, self::DATE_FORMAT, self::TIME_FORMAT, $timeZone, $l) . ' – '
			. ($sameDay
				? $this->dateTimeFormatter->formatTime($end, self::TIME_FORMAT, $timeZone, $l)
				: $this->dateTimeFormatter->formatDateTime($end, self::DATE_FORMAT, self::TIME_FORMAT, $timeZone, $l));
	}

	/**
	 * @param list<BookableResource> $resources
	 */
	private function icsFor(MailType $type, SeriesSnapshot $snapshot, array $resources): ?string {
		$method = match ($type) {
			MailType::Created, MailType::Invitation, MailType::Updated, MailType::Approved => IcsBuilder::METHOD_PUBLISH,
			MailType::Deleted, MailType::Released => IcsBuilder::METHOD_CANCEL,
			MailType::ApprovalRequest, MailType::Rejected, MailType::ReminderStart, MailType::ReminderEnd, MailType::WaitlistAvailable => null,
		};
		if ($method === null) {
			return null;
		}
		$names = [];
		foreach ($resources as $resource) {
			$names[$resource->getId()] = $resource->getName();
		}
		return $this->ics->build([$snapshot], $names, $method);
	}

	/**
	 * @param list<BookableResource> $resources
	 */
	private function timeZone(array $resources): DateTimeZone {
		$resource = $resources[0] ?? null;
		return new DateTimeZone($resource === null ? Schedule::DEFAULT_TIMEZONE : $this->schedules->find($resource->getScheduleId())->timeZoneName());
	}

	/**
	 * @return list<MailRecipient>
	 */
	private function owner(SeriesSnapshot $snapshot): array {
		return $this->userRecipients([$snapshot->series->getOwnerUid()]);
	}

	/**
	 * Participants, invitees and guests.
	 *
	 * @return list<MailRecipient>
	 */
	private function people(SeriesSnapshot $snapshot): array {
		$userIds = [];
		$guests = [];
		foreach ($snapshot->participants as $participant) {
			$userId = $participant->getUserId();
			$email = $participant->getEmail();
			if ($participant->getParticipantRole() === ParticipantRole::Guest && $email !== null) {
				$guests[] = new MailRecipient($email, $participant->getDisplayName());
			} elseif ($userId !== null) {
				$userIds[] = $userId;
			}
		}
		return [...$this->userRecipients($userIds), ...$guests];
	}

	/**
	 * @return list<MailRecipient>
	 */
	private function involved(SeriesSnapshot $snapshot): array {
		return $this->unique([...$this->owner($snapshot), ...$this->people($snapshot)]);
	}

	/**
	 * @return list<MailRecipient>
	 */
	private function admins(SeriesSnapshot $snapshot): array {
		$recipients = [];
		foreach ($this->resources->findByIds($snapshot->resourceIds) as $resource) {
			if (!$resource->getRequiresApproval()) {
				continue;
			}
			foreach ($this->permissions->adminUsersOf($resource) as $admin) {
				$recipient = $this->userRecipient($admin);
				if ($recipient !== null) {
					$recipients[] = $recipient;
				}
			}
		}
		return $this->unique($recipients);
	}

	/**
	 * @param list<string> $userIds
	 * @return list<MailRecipient>
	 */
	private function userRecipients(array $userIds): array {
		$recipients = [];
		foreach ($userIds as $userId) {
			$user = $this->userManager->get($userId);
			$recipient = $user === null ? null : $this->userRecipient($user);
			if ($recipient !== null) {
				$recipients[] = $recipient;
			}
		}
		return $recipients;
	}

	private function userRecipient(IUser $user): ?MailRecipient {
		$email = $user->getEMailAddress();
		return $email === null || $email === '' ? null : new MailRecipient($email, $user->getDisplayName(), $user);
	}

	/**
	 * @param list<MailRecipient> $recipients
	 * @return list<MailRecipient>
	 */
	private function without(string $userId, array $recipients): array {
		return array_values(array_filter($recipients, static fn (MailRecipient $r): bool => $r->user?->getUID() !== $userId));
	}

	/**
	 * @param list<MailRecipient> $recipients
	 * @return list<MailRecipient>
	 */
	private function unique(array $recipients): array {
		$unique = [];
		foreach ($recipients as $recipient) {
			$unique[strtolower($recipient->email)] ??= $recipient;
		}
		return array_values($unique);
	}

	private function displayName(string $userId): string {
		return $this->userManager->getDisplayName($userId) ?? $userId;
	}
}
