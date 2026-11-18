<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Controller;

use OCA\Interspace\AppInfo\Application;
use OCA\Interspace\Controller\PageController;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PageController::class)]
final class PageControllerTest extends TestCase {
	public function testIndexRendersMainTemplateForLoggedInUser(): void {
		$controller = new PageController($this->createStub(IRequest::class));

		$response = $controller->index();

		self::assertInstanceOf(TemplateResponse::class, $response);
		self::assertSame(Application::APP_ID, $response->getApp());
		self::assertSame(PageController::TEMPLATE_MAIN, $response->getTemplateName());
		self::assertSame(TemplateResponse::RENDER_AS_USER, $response->getRenderAs());
		self::assertSame(Http::STATUS_OK, $response->getStatus());
	}
}
