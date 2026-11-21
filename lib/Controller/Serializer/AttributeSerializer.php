<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller\Serializer;

use OCA\Interspace\Db\Attribute;
use OCA\Interspace\ResponseDefinitions;

/**
 * Converts custom attribute definitions into their API representation.
 *
 * @psalm-import-type InterspaceAttribute from ResponseDefinitions
 */
final class AttributeSerializer {
	/**
	 * @return InterspaceAttribute
	 */
	public function attribute(Attribute $attribute): array {
		return [
			'id' => $attribute->getId(),
			'entity' => $attribute->getAttributeEntity()->key(),
			'type' => $attribute->getAttributeType()->key(),
			'label' => $attribute->getLabel(),
			'required' => $attribute->getRequired(),
			'pattern' => $attribute->getPattern(),
			'options' => $attribute->getOptionList(),
			'adminOnly' => $attribute->getAdminOnly(),
			'sortOrder' => $attribute->getSortOrder(),
		];
	}
}
