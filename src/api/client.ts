/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ApiErrorBody, ChangeScope, GeneratedSlot, Me, Occupancy, Reservation, ReservationInput, Resource, Schedule, ScheduleDetails, UserSuggestion } from './types.ts'

import axios, { isAxiosError } from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const BASE = '/apps/interspace/api/v1'
const USER_SEARCH_LIMIT = 10
/** Share type of Nextcloud users in the autocomplete API. */
const SHARE_TYPE_USER = 0

interface OcsEnvelope<T> {
	ocs: { data: T }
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

export const api = {
	me: () => request<Me>('get', '/me'),
	schedules: () => request<Schedule[]>('get', '/schedules'),
	schedule: (id: number) => request<ScheduleDetails>('get', `/schedules/${id}`),
	slots: (scheduleId: number, from: string, days: number) => request<GeneratedSlot[]>('get', `/schedules/${scheduleId}/slots`, { params: { from, days } }),
	resources: () => request<Resource[]>('get', '/resources'),
	occupancy: (resourceIds: number[], start: string, end: string) => request<Occupancy[]>('get', '/reservations', { params: { resourceIds, start, end } }),
	reservation: (id: number) => request<Reservation>('get', `/reservations/${id}`),
	createReservation: (input: ReservationInput) => request<Reservation>('post', '/reservations', { data: input }),
	updateReservation: (id: number, scope: ChangeScope, input: ReservationInput) => request<Reservation>('put', `/reservations/${id}`, { data: { ...input, scope } }),
	deleteReservation: (id: number, scope: ChangeScope) => request<void>('delete', `/reservations/${id}`, { params: { scope } }),
	approveReservation: (id: number) => request<Reservation>('post', `/reservations/${id}/approve`),
	rejectReservation: (id: number, reason: string | null) => request<Reservation>('post', `/reservations/${id}/reject`, { data: { reason } }),
	searchUsers: (search: string) => ocs<UserSuggestion[]>('get', generateOcsUrl('/core/autocomplete/get'), {
		params: { search, itemType: 'interspace', itemId: '', shareTypes: [SHARE_TYPE_USER], limit: USER_SEARCH_LIMIT },
	}),
}

export type Api = typeof api
