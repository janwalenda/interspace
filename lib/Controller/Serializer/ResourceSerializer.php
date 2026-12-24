<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Controller\Serializer;

use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\Permission;
use OCA\Interspace\Db\ResourceGroup;
use OCA\Interspace\Db\ResourceType;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\ResponseDefinitions;

/**
 * Converts resources, permissions, types and groups into their API representation.
 *
 * @psalm-import-type InterspaceAttributeValues from ResponseDefinitions
 * @psalm-import-type InterspaceResource from ResponseDefinitions
 * @psalm-import-type InterspacePermission from ResponseDefinitions
 * @psalm-import-type InterspaceResourceType from ResponseDefinitions
 * @psalm-import-type InterspaceResourceGroup from ResponseDefinitions
 */
final class ResourceSerializer {
	/**
	 * @param PermissionLevel|null $access the current user's access level
	 * @param bool $isAdmin whether the current user administers the resource
	 * @param InterspaceAttributeValues $attributes custom attribute values the user may see
	 * @return InterspaceResource
	 */
	public function resource(BookableResource $resource, ?PermissionLevel $access, bool $isAdmin, array $attributes = []): array {
		return [
			'id' => $resource->getId(),
			'scheduleId' => $resource->getScheduleId(),
			'typeId' => $resource->getTypeId(),
			'groupId' => $resource->getGroupId(),
			'name' => $resource->getName(),
			'description' => $resource->getDescription(),
			'location' => $resource->getLocation(),
			'status' => $resource->getResourceStatus()->key(),
			'statusReason' => $resource->getStatusReason(),
			'minDuration' => $resource->getMinDuration(),
			'maxDuration' => $resource->getMaxDuration(),
			'minNotice' => $resource->getMinNotice(),
			'maxNotice' => $resource->getMaxNotice(),
			'bufferTime' => $resource->getBufferTime(),
			'maxParticipants' => $resource->getMaxParticipants(),
			'allowMultiDay' => $resource->getAllowMultiDay(),
			'requiresApproval' => $resource->getRequiresApproval(),
			'requiresCheckIn' => $resource->getRequiresCheckIn(),
			'autoReleaseAfter' => $resource->getAutoReleaseAfter(),
			'color' => $resource->getColor(),
			'sortOrder' => $resource->getSortOrder(),
			'access' => $access?->key(),
			'isAdmin' => $isAdmin,
			'attributes' => $attributes,
		];
	}

	/**
	 * @return InterspacePermission
	 */
	public function permission(Permission $permission): array {
		return [
			'type' => $permission->getPrincipalTypeEnum()->key(),
			'id' => $permission->getPrincipalId(),
			'level' => $permission->getPermissionLevel()->key(),
		];
	}

	/**
	 * @param InterspaceAttributeValues $attributes custom attribute values the user may see
	 * @return InterspaceResourceType
	 */
	public function type(ResourceType $type, array $attributes = []): array {
		return ['id' => $type->getId(), 'name' => $type->getName(), 'description' => $type->getDescription(), 'attributes' => $attributes];
	}

	/**
	 * @return InterspaceResourceGroup
	 */
	public function group(ResourceGroup $group): array {
		return ['id' => $group->getId(), 'name' => $group->getName(), 'parentId' => $group->getParentId()];
	}
}
