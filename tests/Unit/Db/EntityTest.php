<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Tests\Unit\Db;

use OCA\Interspace\Db\Accessory;
use OCA\Interspace\Db\AdminAssignment;
use OCA\Interspace\Db\Area;
use OCA\Interspace\Db\Attribute;
use OCA\Interspace\Db\AttributeValue;
use OCA\Interspace\Db\BookableResource;
use OCA\Interspace\Db\CalendarToken;
use OCA\Interspace\Db\Participant;
use OCA\Interspace\Db\Permission;
use OCA\Interspace\Db\Reservation;
use OCA\Interspace\Db\ReservationSeries;
use OCA\Interspace\Db\ResourceAccessory;
use OCA\Interspace\Db\ResourceGroup;
use OCA\Interspace\Db\ResourceType;
use OCA\Interspace\Db\Schedule;
use OCA\Interspace\Db\SeriesAccessory;
use OCA\Interspace\Db\SeriesResource;
use OCA\Interspace\Db\Slot;
use OCA\Interspace\Domain\Attribute\AttributeDefinition;
use OCA\Interspace\Domain\Enum\AdminScope;
use OCA\Interspace\Domain\Enum\AttributeEntity;
use OCA\Interspace\Domain\Enum\AttributeType;
use OCA\Interspace\Domain\Enum\CalendarTokenScope;
use OCA\Interspace\Domain\Enum\IsoWeekday;
use OCA\Interspace\Domain\Enum\ParticipantRole;
use OCA\Interspace\Domain\Enum\PermissionLevel;
use OCA\Interspace\Domain\Enum\PrincipalType;
use OCA\Interspace\Domain\Enum\ReservationStatus;
use OCA\Interspace\Domain\Enum\ResourceStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Database drivers may return every column as string; entities must cast them to their declared types.
 */
#[CoversClass(Schedule::class)]
#[CoversClass(Area::class)]
#[CoversClass(Slot::class)]
#[CoversClass(ResourceType::class)]
#[CoversClass(ResourceGroup::class)]
#[CoversClass(BookableResource::class)]
#[CoversClass(Permission::class)]
#[CoversClass(AdminAssignment::class)]
#[CoversClass(ReservationSeries::class)]
#[CoversClass(Reservation::class)]
#[CoversClass(SeriesResource::class)]
#[CoversClass(Participant::class)]
#[CoversClass(CalendarToken::class)]
#[CoversClass(Accessory::class)]
#[CoversClass(ResourceAccessory::class)]
#[CoversClass(SeriesAccessory::class)]
#[CoversClass(Attribute::class)]
#[CoversClass(AttributeValue::class)]
#[UsesClass(AttributeDefinition::class)]
#[UsesClass(AttributeEntity::class)]
#[UsesClass(AttributeType::class)]
final class EntityTest extends TestCase {
	public function testNewEntitiesPersistNotNullDefaultsButLoadedEntitiesStartClean(): void {
		$fresh = new Permission();
		self::assertSame(
			['resourceId' => true, 'principalType' => true, 'principalId' => true, 'level' => true],
			$fresh->getUpdatedFields(),
		);

		$loaded = Permission::fromRow(['id' => '1', 'resource_id' => '2', 'principal_type' => '1', 'principal_id' => 'alice', 'level' => '1']);
		self::assertSame([], $loaded->getUpdatedFields());
	}

	public function testAccessoriesCastQuantitiesAndKeepUnlimitedAsNull(): void {
		$unlimited = Accessory::fromRow(['id' => '1', 'name' => 'Whiteboard', 'description' => null, 'quantity' => null]);
		self::assertSame('Whiteboard', $unlimited->getName());
		self::assertNull($unlimited->getDescription());
		self::assertNull($unlimited->getQuantity());
		self::assertSame(['name' => true], (new Accessory())->getUpdatedFields());

		$binding = ResourceAccessory::fromRow(['id' => '2', 'accessory_id' => '1', 'resource_id' => '9', 'min_quantity' => null, 'max_quantity' => '4']);
		self::assertSame(1, $binding->getAccessoryId());
		self::assertSame(9, $binding->getResourceId());
		self::assertNull($binding->getMinQuantity());
		self::assertSame(4, $binding->getMaxQuantity());
		self::assertSame(['accessoryId' => true, 'resourceId' => true], (new ResourceAccessory())->getUpdatedFields());

		$booked = SeriesAccessory::fromRow(['id' => '3', 'series_id' => '5', 'accessory_id' => '1', 'quantity' => '2']);
		self::assertSame(5, $booked->getSeriesId());
		self::assertSame(1, $booked->getAccessoryId());
		self::assertSame(2, $booked->getQuantity());
		self::assertSame(['seriesId' => true, 'accessoryId' => true, 'quantity' => true], (new SeriesAccessory())->getUpdatedFields());
	}

	public function testAttributesKeepOptionsAsJsonAndBuildDefinitions(): void {
		$attribute = Attribute::fromRow(['id' => '4', 'entity' => '1', 'type' => '3', 'label' => 'Catering', 'required' => '1', 'pattern' => null, 'options' => '["Coffee","Lunch"]', 'admin_only' => '0', 'sort_order' => '2']);
		self::assertSame(AttributeEntity::Reservation, $attribute->getAttributeEntity());
		self::assertSame(AttributeType::Select, $attribute->getAttributeType());
		self::assertSame(['Coffee', 'Lunch'], $attribute->getOptionList());
		self::assertSame(2, $attribute->getSortOrder());
		self::assertEquals(new AttributeDefinition(4, 'Catering', AttributeType::Select, true, null, ['Coffee', 'Lunch'], false), $attribute->definition());

		$fresh = new Attribute();
		$fresh->setAttributeEntity(AttributeEntity::ResourceType);
		$fresh->setAttributeType(AttributeType::Text);
		$fresh->setOptionList(['Grüne Wiese']);
		self::assertSame('["Grüne Wiese"]', $fresh->getOptions());
		$fresh->setOptionList([]);
		self::assertNull($fresh->getOptions());
		self::assertSame([], $fresh->getOptionList());
		self::assertSame(AttributeEntity::ResourceType->value, $fresh->getEntity());

		$value = AttributeValue::fromRow(['id' => '1', 'attribute_id' => '4', 'entity_id' => '9', 'value' => 'Lunch']);
		self::assertSame(4, $value->getAttributeId());
		self::assertSame(9, $value->getEntityId());
		self::assertSame('Lunch', $value->getValue());
		self::assertSame(['attributeId' => true, 'entityId' => true, 'value' => true], (new AttributeValue())->getUpdatedFields());
	}

	public function testScheduleDefaultsAndCasting(): void {
		$default = new Schedule();
		self::assertSame('UTC', $default->getTimezone());
		self::assertSame(IsoWeekday::Monday->value, $default->getWeekStart());
		self::assertSame(Schedule::DEFAULT_DAYS_VISIBLE, $default->getDaysVisible());

		self::assertNull($default->getAreaId());

		$schedule = Schedule::fromRow(['id' => '3', 'area_id' => '9', 'name' => 'Main', 'description' => null, 'timezone' => 'Europe/Berlin', 'week_start' => '7', 'days_visible' => '5', 'created_at' => '100', 'updated_at' => '200']);
		self::assertSame(3, $schedule->getId());
		self::assertSame(9, $schedule->getAreaId());
		self::assertSame('Main', $schedule->getName());
		self::assertNull($schedule->getDescription());
		self::assertSame('Europe/Berlin', $schedule->getTimezone());
		self::assertSame(7, $schedule->getWeekStart());
		self::assertSame(5, $schedule->getDaysVisible());
		self::assertSame(100, $schedule->getCreatedAt());
		self::assertSame(200, $schedule->getUpdatedAt());
	}

	public function testAreaDefaultsAndCasting(): void {
		$default = new Area();
		self::assertNull($default->getParentId());
		self::assertSame(0, $default->getSortOrder());

		$area = Area::fromRow(['id' => '4', 'parent_id' => '2', 'name' => 'District', 'description' => 'North', 'sort_order' => '3', 'created_at' => '100', 'updated_at' => '200']);
		self::assertSame(4, $area->getId());
		self::assertSame(2, $area->getParentId());
		self::assertSame('District', $area->getName());
		self::assertSame('North', $area->getDescription());
		self::assertSame(3, $area->getSortOrder());
		self::assertSame(100, $area->getCreatedAt());
		self::assertSame(200, $area->getUpdatedAt());
	}

	public function testSlotWeekdayIsOptional(): void {
		$everyDay = Slot::fromRow(['id' => '1', 'schedule_id' => '2', 'weekday' => null, 'start_minute' => '480', 'end_minute' => '540', 'bookable' => '1', 'label' => null]);
		self::assertNull($everyDay->getIsoWeekday());
		self::assertSame(2, $everyDay->getScheduleId());
		self::assertSame(480, $everyDay->getStartMinute());
		self::assertSame(540, $everyDay->getEndMinute());
		self::assertTrue($everyDay->getBookable());
		self::assertNull($everyDay->getLabel());

		$friday = new Slot();
		$friday->setIsoWeekday(IsoWeekday::Friday);
		$friday->setLabel('Morning');
		self::assertSame(IsoWeekday::Friday->value, $friday->getWeekday());
		self::assertSame(IsoWeekday::Friday, $friday->getIsoWeekday());
		self::assertSame('Morning', $friday->getLabel());

		$friday->setIsoWeekday(null);
		self::assertNull($friday->getWeekday());
	}

	public function testResourceTypeAndGroup(): void {
		$type = ResourceType::fromRow(['id' => '1', 'name' => 'Room', 'description' => 'Meeting rooms']);
		self::assertSame('Room', $type->getName());
		self::assertSame('Meeting rooms', $type->getDescription());

		$group = ResourceGroup::fromRow(['id' => '2', 'name' => 'Floor 1', 'parent_id' => '1']);
		self::assertSame('Floor 1', $group->getName());
		self::assertSame(1, $group->getParentId());
	}

	public function testBookableResourceCastsRulesAndFlags(): void {
		$resource = BookableResource::fromRow([
			'id' => '9', 'schedule_id' => '1', 'type_id' => null, 'group_id' => '4', 'name' => 'Room A',
			'description' => null, 'location' => 'Floor 1', 'status' => '2', 'status_reason' => 'Renovation',
			'min_duration' => '15', 'max_duration' => '240', 'min_notice' => '60', 'max_notice' => '43200',
			'buffer_time' => '10', 'max_participants' => '8', 'allow_multi_day' => '0', 'requires_approval' => '1',
			'color' => '#0082c9', 'sort_order' => '3', 'created_at' => '1', 'updated_at' => '2',
		]);

		self::assertSame(ResourceStatus::Unavailable, $resource->getResourceStatus());
		self::assertSame('Renovation', $resource->getStatusReason());
		self::assertNull($resource->getTypeId());
		self::assertSame(4, $resource->getGroupId());
		self::assertSame('Floor 1', $resource->getLocation());
		self::assertSame(15, $resource->getMinDuration());
		self::assertSame(240, $resource->getMaxDuration());
		self::assertSame(60, $resource->getMinNotice());
		self::assertSame(43200, $resource->getMaxNotice());
		self::assertSame(10, $resource->getBufferTime());
		self::assertSame(8, $resource->getMaxParticipants());
		self::assertFalse($resource->getAllowMultiDay());
		self::assertTrue($resource->getRequiresApproval());
		self::assertSame('#0082c9', $resource->getColor());
		self::assertSame(3, $resource->getSortOrder());

		$resource->setResourceStatus(ResourceStatus::Hidden);
		self::assertSame(ResourceStatus::Hidden->value, $resource->getStatus());
	}

	public function testPermissionEnums(): void {
		$permission = Permission::fromRow(['id' => '1', 'resource_id' => '2', 'principal_type' => '2', 'principal_id' => 'staff', 'level' => '2']);
		self::assertSame(PrincipalType::Group, $permission->getPrincipalTypeEnum());
		self::assertSame(PermissionLevel::Book, $permission->getPermissionLevel());
		self::assertSame('staff', $permission->getPrincipalId());

		$permission->setPrincipalTypeEnum(PrincipalType::User);
		$permission->setPermissionLevel(PermissionLevel::View);
		self::assertSame(PrincipalType::User->value, $permission->getPrincipalType());
		self::assertSame(PermissionLevel::View->value, $permission->getLevel());
	}

	public function testAdminAssignmentScope(): void {
		$assignment = AdminAssignment::fromRow(['id' => '1', 'scope' => '3', 'scope_id' => '7', 'principal_type' => '2', 'principal_id' => 'facility']);
		self::assertSame(AdminScope::Resource, $assignment->getAdminScope());
		self::assertSame(7, $assignment->getScopeId());
		self::assertSame(PrincipalType::Group, $assignment->getPrincipalTypeEnum());
		self::assertSame('facility', $assignment->getPrincipalId());

		$assignment->setAdminScope(AdminScope::Area);
		$assignment->setPrincipalTypeEnum(PrincipalType::User);
		self::assertSame(AdminScope::Area->value, $assignment->getScope());
		self::assertSame(PrincipalType::User->value, $assignment->getPrincipalType());
	}

	public function testReservationSeriesStatusDefaultsToPending(): void {
		self::assertSame(ReservationStatus::Pending, (new ReservationSeries())->getReservationStatus());

		$series = ReservationSeries::fromRow(['id' => '1', 'reference' => 'ABC', 'owner_uid' => 'alice', 'title' => 'Sync', 'description' => null, 'status' => '1', 'recurrence' => '{"type":"daily"}', 'created_at' => '1', 'updated_at' => '1']);
		self::assertSame(ReservationStatus::Approved, $series->getReservationStatus());
		self::assertSame('{"type":"daily"}', $series->getRecurrence());

		$series->setReservationStatus(ReservationStatus::Cancelled);
		self::assertSame(ReservationStatus::Cancelled->value, $series->getStatus());
	}

	public function testReservationAndLinks(): void {
		$reservation = Reservation::fromRow(['id' => '5', 'series_id' => '1', 'starts_at' => '1795000000', 'ends_at' => '1795003600']);
		self::assertSame(1_795_000_000, $reservation->getStartsAt());
		self::assertSame(1_795_003_600, $reservation->getEndsAt());

		$link = SeriesResource::fromRow(['id' => '1', 'series_id' => '5', 'resource_id' => '9']);
		self::assertSame(5, $link->getSeriesId());
		self::assertSame(9, $link->getResourceId());
	}

	public function testParticipantRole(): void {
		$guest = Participant::fromRow(['id' => '1', 'series_id' => '1', 'role' => '3', 'user_id' => null, 'email' => 'guest@example.com', 'display_name' => 'Guest']);
		self::assertSame(ParticipantRole::Guest, $guest->getParticipantRole());
		self::assertSame('guest@example.com', $guest->getEmail());
		self::assertSame('Guest', $guest->getDisplayName());

		$guest->setParticipantRole(ParticipantRole::Invitee);
		self::assertSame(ParticipantRole::Invitee->value, $guest->getRole());
	}

	public function testCalendarTokenScope(): void {
		$token = CalendarToken::fromRow(['id' => '1', 'token' => 'secret', 'owner_uid' => 'alice', 'scope' => '2', 'scope_id' => '9', 'created_at' => '10']);
		self::assertSame(CalendarTokenScope::Resource, $token->getCalendarTokenScope());

		$token->setCalendarTokenScope(CalendarTokenScope::User);
		self::assertSame(CalendarTokenScope::User->value, $token->getScope());
	}
}
