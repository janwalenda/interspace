/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Accessory, AccessoryInput, AdminAssignments, Admins, AdminScope, ApiErrorBody, Area, AreaInput, Attribute, AttributeInput, AttributeValues, Blackout, BlackoutConflict, BlackoutConflictMode, BlackoutInput, BlackoutPeriod, BlackoutResult, ChangeScope, GeneratedSlot, Me, Occupancy, Permission, Quota, QuotaInput, Reservation, ReservationInput, Resource, ResourceGroup, ResourceInput, ResourceType, Schedule, ScheduleDetails, ScheduleInput, Settings, UserSuggestion, WaitlistEntry } from './types.ts'

import axios, { isAxiosError } from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const BASE = '/apps/interspace/api/v1'
const SEARCH_LIMIT = 10
/** Share types of Nextcloud users and groups in the autocomplete API. */
const SHARE_TYPE_USER = 0
const SHARE_TYPE_GROUP = 1

interface OcsEnvelope<T> {
	ocs: { data: T }
}

/** A custom attribute value as the API sends and receives it. */
export interface AttributeValueEntry {
	attributeId: number
	value: string | boolean | null
}

/** An entity as the API sends it, with its attribute values as a list. */
type Wire<T extends { attributes: AttributeValues }> = Omit<T, 'attributes'> & { attributes: AttributeValueEntry[] }

/**
 * Attribute values as a list for the API.
 *
 * @param values values keyed by attribute ID
 */
export function attributeEntries(values: AttributeValues): AttributeValueEntry[] {
	return Object.entries(values).map(([id, value]) => ({ attributeId: Number(id), value }))
}

/**
 * An entity from the API with its attribute values keyed by attribute ID.
 *
 * @param item the entity as the API sent it
 */
function withValues<T extends { attributes: AttributeValues }>(item: Wire<T>): Omit<T, 'attributes'> & { attributes: AttributeValues } {
	return { ...item, attributes: Object.fromEntries(item.attributes.map((entry) => [entry.attributeId, entry.value])) }
}

/**
 * An API call failed. Carries the server's error body when there is one.
 */
export class ApiError extends Error {
	constructor(
		message: string,
		public readonly status: number | null,
		public readonly body: ApiErrorBody | null,
	) {
		super(message)
		this.name = 'ApiError'
	}
}

/**
 * Absolute OCS URL of an Interspace API path.
 *
 * @param path path below /apps/interspace/api/v1
 */
function url(path: string): string {
	return generateOcsUrl(BASE + path)
}

/**
 * Call an OCS endpoint and unwrap the envelope; failures become ApiError.
 *
 * @param method HTTP method
 * @param ocsUrl absolute OCS URL
 * @param payload optional query parameters and request body
 * @param payload.params query parameters
 * @param payload.data JSON request body
 */
async function ocs<T>(method: 'get' | 'post' | 'put' | 'delete', ocsUrl: string, payload?: { params?: unknown, data?: unknown }): Promise<T> {
	try {
		const response = await axios.request<OcsEnvelope<T> | ''>({ method, url: ocsUrl, params: payload?.params, data: payload?.data })
		// 204 No Content responses have no envelope.
		return (response.data === '' ? undefined : response.data.ocs.data) as T
	} catch (error) {
		if (isAxiosError<OcsEnvelope<ApiErrorBody>>(error)) {
			const body = error.response?.data?.ocs?.data ?? null
			throw new ApiError(body?.message ?? error.message, error.response?.status ?? null, body)
		}
		throw error
	}
}

/**
 * Call the API and unwrap the OCS envelope; failures become ApiError.
 *
 * @param method HTTP method
 * @param path path below /apps/interspace/api/v1
 * @param payload optional query parameters and request body
 * @param payload.params query parameters
 * @param payload.data JSON request body
 */
async function request<T>(method: 'get' | 'post' | 'put' | 'delete', path: string, payload?: { params?: unknown, data?: unknown }): Promise<T> {
	return ocs<T>(method, url(path), payload)
}

/**
 * A request that answers with a reservation.
 *
 * @param method HTTP method
 * @param path path below the API base
 * @param payload query parameters and body
 * @param payload.params query parameters
 * @param payload.data request body
 */
async function reservationRequest(method: 'get' | 'post' | 'put', path: string, payload?: { params?: unknown, data?: unknown }): Promise<Reservation> {
	return withValues<Reservation>(await request<Wire<Reservation>>(method, path, payload))
}

/**
 * A request that sends a resource and answers with the saved one.
 *
 * @param method HTTP method
 * @param path path below the API base
 * @param input the resource
 */
async function saveResource(method: 'post' | 'put', path: string, input: ResourceInput): Promise<Resource> {
	return withValues<Resource>(await request<Wire<Resource>>(method, path, { data: { ...input, attributes: attributeEntries(input.attributes) } }))
}

/**
 * A request that sends a resource type and answers with the saved one.
 *
 * @param method HTTP method
 * @param path path below the API base
 * @param data the type
 * @param data.name its name
 * @param data.description its description
 * @param data.attributes its attribute values
 */
async function saveResourceType(method: 'post' | 'put', path: string, data: { name: string, description: string | null, attributes: AttributeValues }): Promise<ResourceType> {
	return withValues<ResourceType>(await request<Wire<ResourceType>>(method, path, { data: { ...data, attributes: attributeEntries(data.attributes) } }))
}

export const api = {
	me: () => request<Me>('get', '/me'),
	schedules: () => request<Schedule[]>('get', '/schedules'),
	schedule: (id: number) => request<ScheduleDetails>('get', `/schedules/${id}`),
	slots: (scheduleId: number, from: string, days: number) => request<GeneratedSlot[]>('get', `/schedules/${scheduleId}/slots`, { params: { from, days } }),
	resources: async (): Promise<Resource[]> => (await request<Wire<Resource>[]>('get', '/resources')).map((resource) => withValues<Resource>(resource)),
	occupancy: (resourceIds: number[], start: string, end: string) => request<Occupancy[]>('get', '/reservations', { params: { resourceIds, start, end } }),
	reservation: (id: number) => reservationRequest('get', `/reservations/${id}`),
	createReservation: (input: ReservationInput) => reservationRequest('post', '/reservations', { data: { ...input, attributes: attributeEntries(input.attributes) } }),
	updateReservation: (id: number, scope: ChangeScope, input: ReservationInput) => reservationRequest('put', `/reservations/${id}`, { data: { ...input, attributes: attributeEntries(input.attributes), scope } }),
	deleteReservation: (id: number, scope: ChangeScope) => request<void>('delete', `/reservations/${id}`, { params: { scope } }),
	checkIn: (id: number) => reservationRequest('post', `/reservations/${id}/check-in`),
	checkOut: (id: number) => reservationRequest('post', `/reservations/${id}/check-out`),
	waitlist: () => request<WaitlistEntry[]>('get', '/waitlist'),
	joinWaitlist: (resourceId: number, start: string, end: string) => request<WaitlistEntry>('post', '/waitlist', { data: { resourceId, start, end } }),
	leaveWaitlist: (id: number) => request<void>('delete', `/waitlist/${id}`),
	approveReservation: (id: number) => reservationRequest('post', `/reservations/${id}/approve`),
	rejectReservation: (id: number, reason: string | null) => reservationRequest('post', `/reservations/${id}/reject`, { data: { reason } }),
	searchUsers: (search: string) => autocomplete(search, SHARE_TYPE_USER),
	searchGroups: (search: string) => autocomplete(search, SHARE_TYPE_GROUP),

	// Administration
	createSchedule: (input: ScheduleInput) => request<ScheduleDetails>('post', '/schedules', { data: input }),
	updateSchedule: (id: number, input: ScheduleInput) => request<ScheduleDetails>('put', `/schedules/${id}`, { data: input }),
	deleteSchedule: (id: number) => request<void>('delete', `/schedules/${id}`),
	createResource: (input: ResourceInput) => saveResource('post', '/resources', input),
	updateResource: (id: number, input: ResourceInput) => saveResource('put', `/resources/${id}`, input),
	deleteResource: (id: number) => request<void>('delete', `/resources/${id}`),
	permissions: (resourceId: number) => request<Permission[]>('get', `/resources/${resourceId}/permissions`),
	setPermissions: (resourceId: number, permissions: Permission[]) => request<Permission[]>('put', `/resources/${resourceId}/permissions`, { data: { permissions } }),
	resourceTypes: async (): Promise<ResourceType[]> => (await request<Wire<ResourceType>[]>('get', '/resource-types')).map((type) => withValues<ResourceType>(type)),
	createResourceType: (name: string, description: string | null, attributes: AttributeValues = {}) => saveResourceType('post', '/resource-types', { name, description, attributes }),
	updateResourceType: (id: number, name: string, description: string | null, attributes: AttributeValues = {}) => saveResourceType('put', `/resource-types/${id}`, { name, description, attributes }),
	deleteResourceType: (id: number) => request<void>('delete', `/resource-types/${id}`),
	resourceGroups: () => request<ResourceGroup[]>('get', '/resource-groups'),
	createResourceGroup: (name: string, parentId: number | null) => request<ResourceGroup>('post', '/resource-groups', { data: { name, parentId } }),
	updateResourceGroup: (id: number, name: string, parentId: number | null) => request<ResourceGroup>('put', `/resource-groups/${id}`, { data: { name, parentId } }),
	deleteResourceGroup: (id: number) => request<void>('delete', `/resource-groups/${id}`),
	admins: (scope: AdminScope, scopeId: number | null = null) => request<AdminAssignments>('get', `/admins/${scope}`, { params: scopeId === null ? {} : { scopeId } }),
	setAdmins: (scope: AdminScope, scopeId: number | null, admins: Admins) => request<AdminAssignments>('put', `/admins/${scope}`, {
		data: { groups: admins.groups, users: admins.users.map((user) => user.id), ...(scopeId === null ? {} : { scopeId }) },
	}),
	areas: () => request<Area[]>('get', '/areas'),
	createArea: (input: AreaInput) => request<Area>('post', '/areas', { data: input }),
	updateArea: (id: number, input: AreaInput) => request<Area>('put', `/areas/${id}`, { data: input }),
	deleteArea: (id: number) => request<void>('delete', `/areas/${id}`),
	quotas: () => request<Quota[]>('get', '/quotas'),
	createQuota: (input: QuotaInput) => request<Quota>('post', '/quotas', { data: input }),
	updateQuota: (id: number, input: QuotaInput) => request<Quota>('put', `/quotas/${id}`, { data: input }),
	deleteQuota: (id: number) => request<void>('delete', `/quotas/${id}`),
	blackouts: () => request<Blackout[]>('get', '/blackouts'),
	blackoutPeriods: (resourceIds: number[], start: string, end: string) => request<BlackoutPeriod[]>('get', '/blackouts/periods', { params: { resourceIds, start, end } }),
	blackoutConflicts: (input: BlackoutInput) => request<BlackoutConflict[]>('post', '/blackouts/conflicts', { data: input }),
	createBlackout: (input: BlackoutInput, conflicts: BlackoutConflictMode) => request<BlackoutResult>('post', '/blackouts', { data: { ...input, conflicts } }),
	updateBlackout: (id: number, input: BlackoutInput, conflicts: BlackoutConflictMode) => request<BlackoutResult>('put', `/blackouts/${id}`, { data: { ...input, conflicts } }),
	deleteBlackout: (id: number) => request<void>('delete', `/blackouts/${id}`),
	accessories: () => request<Accessory[]>('get', '/accessories'),
	createAccessory: (input: AccessoryInput) => request<Accessory>('post', '/accessories', { data: input }),
	updateAccessory: (id: number, input: AccessoryInput) => request<Accessory>('put', `/accessories/${id}`, { data: input }),
	deleteAccessory: (id: number) => request<void>('delete', `/accessories/${id}`),
	attributes: () => request<Attribute[]>('get', '/attributes'),
	createAttribute: (input: AttributeInput) => request<Attribute>('post', '/attributes', { data: input }),
	updateAttribute: (id: number, input: AttributeInput) => request<Attribute>('put', `/attributes/${id}`, { data: input }),
	deleteAttribute: (id: number) => request<void>('delete', `/attributes/${id}`),
	settings: () => request<Settings>('get', '/settings'),
	updateSettings: (settings: Settings) => request<Settings>('put', '/settings', { data: settings }),
}

/**
 * Search Nextcloud users or groups through the sharing autocomplete.
 *
 * @param search what the user typed
 * @param shareType SHARE_TYPE_USER or SHARE_TYPE_GROUP
 */
function autocomplete(search: string, shareType: number): Promise<UserSuggestion[]> {
	return ocs<UserSuggestion[]>('get', generateOcsUrl('/core/autocomplete/get'), {
		params: { search, itemType: 'interspace', itemId: '', shareTypes: [shareType], limit: SEARCH_LIMIT },
	})
}

export type Api = typeof api
