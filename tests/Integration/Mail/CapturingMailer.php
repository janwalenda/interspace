<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Mail;

use OCP\Mail\IAttachment;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use RuntimeException;

/**
 * Builds real Nextcloud mail templates but captures messages instead of sending them.
 */
final class CapturingMailer implements IMailer {
	/** @var list<CapturedMessage> */
	public array $sent = [];
	/** @var list<string> recipients for which sending fails */
	public array $failFor = [];

	public function __construct(
		private readonly IMailer $real,
	) {
	}

	/**
	 * @return list<string> "recipient: subject" of every captured mail
	 */
	public function summary(): array {
		return array_map(static fn (CapturedMessage $m): string => $m->recipient() . ': ' . $m->subject(), $this->sent);
	}

	#[\Override]
	public function createMessage(): IMessage {
		return new CapturedMessage();
	}

	#[\Override]
	public function createAttachment($data = null, $filename = null, $contentType = null): IAttachment {
		return new CapturedAttachment((string)$data, (string)$filename, (string)$contentType);
	}

	#[\Override]
	public function createAttachmentFromPath(string $path, $contentType = null): IAttachment {
		throw new RuntimeException('Not supported in tests');
	}

	#[\Override]
	public function createEMailTemplate(string $emailId, array $data = []): IEMailTemplate {
		return $this->real->createEMailTemplate($emailId, $data);
	}

	#[\Override]
	public function send(IMessage $message): array {
		if (!$message instanceof CapturedMessage) {
			throw new RuntimeException('Unexpected message');
		}
		if (in_array($message->recipient(), $this->failFor, true)) {
			throw new RuntimeException('SMTP down for ' . $message->recipient());
		}
		$this->sent[] = $message;
		return [];
	}

	#[\Override]
	public function validateMailAddress(string $email): bool {
		return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
	}
}
