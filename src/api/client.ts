/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ApiErrorBody, GeneratedSlot, Me, Occupancy, Reservation, Resource, Schedule, ScheduleDetails } from './types.ts'

import axios, { isAxiosError } from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const BASE = '/apps/interspace/api/v1'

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
 * Call the API and unwrap the OCS envelope; failures become ApiError.
 *
 * @param method HTTP method
 * @param path path below /apps/interspace/api/v1
 * @param payload optional query parameters and request body
 * @param payload.params query parameters
 * @param payload.data JSON request body
 */
async function request<T>(method: 'get' | 'post' | 'put' | 'delete', path: string, payload?: { params?: unknown, data?: unknown }): Promise<T> {
	try {
		const response = await axios.request<OcsEnvelope<T>>({ method, url: url(path), params: payload?.params, data: payload?.data })
		return response.data.ocs.data
	} catch (error) {
		if (isAxiosError<OcsEnvelope<ApiErrorBody>>(error)) {
			const body = error.response?.data?.ocs?.data ?? null
			throw new ApiError(body?.message ?? error.message, error.response?.status ?? null, body)
		}
		throw error
	}
}

export const api = {
	me: () => request<Me>('get', '/me'),
	schedules: () => request<Schedule[]>('get', '/schedules'),
	schedule: (id: number) => request<ScheduleDetails>('get', `/schedules/${id}`),
	slots: (scheduleId: number, from: string, days: number) => request<GeneratedSlot[]>('get', `/schedules/${scheduleId}/slots`, { params: { from, days } }),
	resources: () => request<Resource[]>('get', '/resources'),
	occupancy: (resourceIds: number[], start: string, end: string) => request<Occupancy[]>('get', '/reservations', { params: { resourceIds, start, end } }),
	reservation: (id: number) => request<Reservation>('get', `/reservations/${id}`),
}

export type Api = typeof api
