<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Mail;

use OCP\Mail\IAttachment;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMessage;

/**
 * Records what a mail would contain instead of sending it.
 */
final class CapturedMessage implements IMessage {
	/** @var array<array-key, string> */
	public array $to = [];
	public ?IEMailTemplate $template = null;
	/** @var list<CapturedAttachment> */
	public array $attachments = [];

	public function recipient(): string {
		return (string)array_key_first($this->to);
	}

	public function subject(): string {
		return $this->template?->renderSubject() ?? '';
	}

	public function text(): string {
		return $this->template?->renderText() ?? '';
	}

	#[\Override]
	public function setTo(array $recipients): IMessage {
		/** @var array<array-key, string> $recipients */
		$this->to = $recipients;
		return $this;
	}

	#[\Override]
	public function useTemplate(IEMailTemplate $emailTemplate): IMessage {
		$this->template = $emailTemplate;
		return $this;
	}

	#[\Override]
	public function attach(IAttachment $attachment): IMessage {
		if ($attachment instanceof CapturedAttachment) {
			$this->attachments[] = $attachment;
		}
		return $this;
	}

	#[\Override]
	public function setSubject(string $subject): IMessage {
		return $this;
	}

	#[\Override]
	public function setPlainBody(string $body): IMessage {
		return $this;
	}

	#[\Override]
	public function setHtmlBody(string $body): IMessage {
		return $this;
	}

	#[\Override]
	public function attachInline(string $body, string $name, ?string $contentType = null): IMessage {
		return $this;
	}

	#[\Override]
	public function setFrom(array $addresses): IMessage {
		return $this;
	}

	#[\Override]
	public function setReplyTo(array $addresses): IMessage {
		return $this;
	}

	#[\Override]
	public function setCc(array $recipients): IMessage {
		return $this;
	}

	#[\Override]
	public function setBcc(array $recipients): IMessage {
		return $this;
	}

	#[\Override]
	public function setAutoSubmitted(string $value): IMessage {
		return $this;
	}
}
