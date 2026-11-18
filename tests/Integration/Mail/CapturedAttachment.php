<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Integration\Mail;

use OCP\Mail\IAttachment;

final class CapturedAttachment implements IAttachment {
	public function __construct(
		public string $body = '',
		public string $filename = '',
		public string $contentType = '',
	) {
	}

	#[\Override]
	public function setFilename(string $filename): IAttachment {
		$this->filename = $filename;
		return $this;
	}

	#[\Override]
	public function setContentType(string $contentType): IAttachment {
		$this->contentType = $contentType;
		return $this;
	}

	#[\Override]
	public function setBody(string $body): IAttachment {
		$this->body = $body;
		return $this;
	}
}
