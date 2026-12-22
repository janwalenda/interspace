/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// Mirrors lib/ResponseDefinitions.php. Times are ISO 8601 strings with offset.

export type ResourceStatus = 'available' | 'unavailable' | 'hidden'
export type AccessLevel = 'view' | 'book'
export type ReservationStatus = 'approved' | 'pending' | 'rejected' | 'cancelled'
export type ChangeScope = 'this' | 'future' | 'all'

export type AttributeEntity = 'reservation' | 'resource' | 'resource_type'
export type AttributeType = 'text' | 'multiline' | 'select' | 'checkbox' | 'date'

/** Custom attribute values keyed by attribute ID: text, or a boolean for checkboxes. */
export type AttributeValues = Record<number, string | boolean | null>

export interface Attribute {
	id: number
	entity: AttributeEntity
	type: AttributeType
	label: string
	required: boolean
	/** regular expression for text attributes */
	pattern: string | null
	/** choices of a select attribute */
	options: string[]
	/** only administrators see and change the value */
	adminOnly: boolean
	sortOrder: number
}

export type AttributeInput = Omit<Attribute, 'id'>

export interface Me {
	userId: string
	isAppAdmin: boolean
	/** whether the user administers anything and may open the management view */
	canManage: boolean
	/** areas the user administers, directly or through a parent area */
	areas: number[]
	/** schedules the user administers, directly or through an area */
	schedules: number[]
	/** resources the user administers directly */
	resources: number[]
}

export interface Area {
	id: number
	parentId: number | null
	name: string
	description: string | null
	sortOrder: number
	/** whether the user may edit the area, create sub-areas and schedules in it */
	canEdit: boolean
	/** whether the user may move or delete the area */
	canDelete: boolean
}

export type AreaInput = Pick<Area, 'name' | 'description' | 'parentId' | 'sortOrder'>

export interface Slot {
	weekday: number | null
	startMinute: number
	endMinute: number
	bookable: boolean
	label: string | null
}

export interface Schedule {
	id: number
	areaId: number | null
	name: string
	description: string | null
	timezone: string
	weekStart: number
	daysVisible: number
}

export interface ScheduleDetails extends Schedule {
	slots: Slot[]
}

export interface GeneratedSlot {
	start: string
	end: string
	bookable: boolean
	label: string | null
}

export interface Resource {
	id: number
	scheduleId: number
	typeId: number | null
	groupId: number | null
	name: string
	description: string | null
	location: string | null
	status: ResourceStatus
	statusReason: string | null
	minDuration: number | null
	maxDuration: number | null
	minNotice: number | null
	maxNotice: number | null
	bufferTime: number | null
	maxParticipants: number | null
	allowMultiDay: boolean
	requiresApproval: boolean
	requiresCheckIn: boolean
	/** minutes after the start to release reservations nobody checked in to */
	autoReleaseAfter: number | null
	color: string | null
	sortOrder: number | null
	access: AccessLevel | null
	isAdmin: boolean
	attributes: AttributeValues
}

export interface Occupancy {
	id: number
	seriesId: number
	resourceIds: number[]
	start: string
	end: string
	status: ReservationStatus
	isRecurring: boolean
	reference: string | null
	title: string | null
	owner: string | null
	isOwner: boolean
	canEdit: boolean
}

export interface Guest {
	email: string
	name: string | null
}

/** An accessory and how many of it are booked for every occurrence. */
export interface BookedAccessory {
	id: number
	quantity: number
}

export interface Reservation {
	id: number
	seriesId: number
	reference: string
	title: string
	description: string | null
	start: string
	end: string
	status: ReservationStatus
	resourceIds: number[]
	recurrence: Record<string, unknown> | null
	occurrences: number
	owner: string
	participants: string[]
	invitees: string[]
	guests: Guest[]
	accessories: BookedAccessory[]
	attributes: AttributeValues
	reminders: Reminders
	/** check-in status; null if the booked resources do not require check-in */
	checkIn: CheckIn | null
	canEdit: boolean
	/** Display names of the owner, participants and invitees, keyed by user ID. */
	displayNames: Record<string, string>
}

export type RecurrenceType = 'daily' | 'weekly' | 'monthly_by_day' | 'monthly_by_weekday' | 'yearly' | 'custom'

export interface RecurrenceInput {
	type: RecurrenceType
	interval?: number
	weekdays?: number[]
	count?: number
	until?: string
	dates?: string[]
}

export interface ReservationInput {
	resourceIds: number[]
	title: string
	description: string | null
	start: string
	end: string
	recurrence: RecurrenceInput | null
	participants: string[]
	invitees: string[]
	guests: Guest[]
	accessories: BookedAccessory[]
	attributes: AttributeValues
	reminders: Reminders
}

/** A booked time the current user waits for. */
export interface WaitlistEntry {
	id: number
	resourceId: number
	start: string
	end: string
	createdAt: string
}

export interface CheckIn {
	checkedInAt: string | null
	checkedOutAt: string | null
	/** when the occurrence is released unless somebody checks in */
	releaseAt: string | null
	canCheckIn: boolean
	canCheckOut: boolean
}

/** Minutes before the start and the end to remind everybody involved; null for no reminder. */
export interface Reminders {
	beforeStart: number | null
	beforeEnd: number | null
}

export interface UserSuggestion {
	id: string
	label: string
	subline: string
}

export interface ValidationError {
	field: string
	code: string
	message: string
}

export interface RuleViolation {
	code: string
	message: string
	resourceId: number | null
	start: string | null
	parameters: Record<string, number | string>
}

export interface ApiErrorBody {
	message: string
	errors?: ValidationError[]
	violations?: RuleViolation[]
}

export interface ScheduleInput {
	areaId: number | null
	name: string
	description: string | null
	timezone: string
	weekStart: number
	daysVisible: number
	slots: Slot[]
}

export type ResourceInput = Omit<Resource, 'id' | 'access' | 'isAdmin'>

export type PrincipalType = 'user' | 'group'

export interface Permission {
	type: PrincipalType
	id: string
	level: AccessLevel
}

export interface ResourceType {
	id: number
	name: string
	description: string | null
	attributes: AttributeValues
}

export interface ResourceGroup {
	id: number
	name: string
	parentId: number | null
}

/** A resource an accessory is bound to, with limits per reservation. */
export interface AccessoryResource {
	resourceId: number
	minQuantity: number | null
	maxQuantity: number | null
}

export interface Accessory {
	id: number
	name: string
	description: string | null
	/** number in stock; null means unlimited */
	quantity: number | null
	/** resources it goes with; empty means every resource */
	resources: AccessoryResource[]
}

export type AccessoryInput = Omit<Accessory, 'id'>

export type AdminScope = 'app' | 'area' | 'schedule' | 'resource'

export interface AdminUser {
	id: string
	displayName: string
}

/** Nextcloud groups and users administering a scope */
export interface Admins {
	groups: string[]
	users: AdminUser[]
}

export interface AdminAssignments extends Admins {
	scope: AdminScope
	scopeId: number | null
}

export interface Settings {
	pendingBlocksSlots: boolean
}

export type BlackoutConflictMode = 'keep' | 'cancel'

export interface Blackout {
	id: number
	title: string
	scheduleId: number
	resourceIds: number[]
	start: string
	end: string
	recurrence: Record<string, unknown> | null
	occurrences: number
}

export interface BlackoutPeriod {
	blackoutId: number
	title: string
	resourceIds: number[]
	start: string
	end: string
}

export interface BlackoutConflict {
	reservationId: number
	seriesId: number
	title: string
	owner: string
	start: string
	end: string
	resourceIds: number[]
}

export interface BlackoutResult {
	blackout: Blackout
	cancelled: BlackoutConflict[]
	kept: BlackoutConflict[]
}

export interface BlackoutInput {
	resourceIds: number[]
	title: string
	start: string
	end: string
	recurrence: RecurrenceInput | null
}

export type QuotaUnit = 'hours' | 'reservations'
export type QuotaPeriod = 'day' | 'week' | 'month' | 'year'

export interface Quota {
	id: number
	unit: QuotaUnit
	/** hours or reservations per period */
	amount: number
	period: QuotaPeriod
	/** Nextcloud group the quota applies to; everybody if null */
	groupId: string | null
	/** only bookings in this schedule count */
	scheduleId: number | null
	/** only bookings of this resource count */
	resourceId: number | null
}

export type QuotaInput = Omit<Quota, 'id'>
