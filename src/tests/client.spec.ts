/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { AxiosError, AxiosHeaders } from 'axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { api, ApiError } from '../api/client.ts'

const axios = vi.hoisted(() => ({ request: vi.fn() }))
vi.mock('@nextcloud/axios', async () => ({ default: axios, isAxiosError: (await import('axios')).isAxiosError }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (path: string) => `/ocs/v2.php${path}` }))

describe('API client', () => {
	beforeEach(() => {
		axios.request.mockReset()
	})

	it('unwraps the OCS envelope', async () => {
		axios.request.mockResolvedValue({ data: { ocs: { data: { userId: 'alice', isAppAdmin: false } } } })

		await expect(api.me()).resolves.toEqual({ userId: 'alice', isAppAdmin: false })
		expect(axios.request).toHaveBeenCalledWith({ method: 'get', url: '/ocs/v2.php/apps/interspace/api/v1/me', params: undefined, data: undefined })
	})

	it('accepts responses without content', async () => {
		axios.request.mockResolvedValue({ status: 204, data: '' })

		await expect(api.deleteReservation(5, 'future')).resolves.toBeUndefined()
		expect(axios.request).toHaveBeenCalledWith(expect.objectContaining({ method: 'delete', url: '/ocs/v2.php/apps/interspace/api/v1/reservations/5', params: { scope: 'future' } }))
	})

	it('sends changes with their scope and searches Nextcloud users', async () => {
		axios.request.mockResolvedValue({ data: { ocs: { data: { attributes: [] } } } })
		const input = { resourceIds: [1], title: 'T', description: null, start: 's', end: 'e', recurrence: null, participants: [], invitees: [], guests: [], accessories: [], attributes: {}, reminders: { beforeStart: null, beforeEnd: null } }

		await api.updateReservation(5, 'all', input)
		await api.rejectReservation(5, null)
		await api.searchUsers('ali')
		await api.createBlackout({ ...input, recurrence: null }, 'cancel')

		expect(axios.request.mock.calls.map(([config]) => [config.method, config.url, config.data, config.params])).toEqual([
			['put', '/ocs/v2.php/apps/interspace/api/v1/reservations/5', { ...input, attributes: [], scope: 'all' }, undefined],
			['post', '/ocs/v2.php/apps/interspace/api/v1/reservations/5/reject', { reason: null }, undefined],
			['get', '/ocs/v2.php/core/autocomplete/get', undefined, { search: 'ali', itemType: 'interspace', itemId: '', shareTypes: [0], limit: 10 }],
			['post', '/ocs/v2.php/apps/interspace/api/v1/blackouts', { ...input, recurrence: null, conflicts: 'cancel' }, undefined],
		])
	})

	it('manages accessories', async () => {
		axios.request.mockResolvedValue({ data: { ocs: { data: [] } } })
		const input = { name: 'Projector', description: null, quantity: 2, resources: [{ resourceId: 1, minQuantity: null, maxQuantity: 1 }] }

		await api.accessories()
		await api.createAccessory(input)
		await api.updateAccessory(7, input)
		await api.deleteAccessory(7)

		expect(axios.request.mock.calls.map(([config]) => [config.method, config.url, config.data])).toEqual([
			['get', '/ocs/v2.php/apps/interspace/api/v1/accessories', undefined],
			['post', '/ocs/v2.php/apps/interspace/api/v1/accessories', input],
			['put', '/ocs/v2.php/apps/interspace/api/v1/accessories/7', input],
			['delete', '/ocs/v2.php/apps/interspace/api/v1/accessories/7', undefined],
		])
	})

	it('manages custom attributes and sends them with resource types', async () => {
		axios.request.mockResolvedValue({ data: { ocs: { data: [] } } })
		const input = { entity: 'resource' as const, type: 'text' as const, label: 'Seats', required: false, pattern: null, options: [], adminOnly: false, sortOrder: 0 }

		await api.attributes()
		await api.createAttribute(input)
		await api.updateAttribute(3, input)
		await api.deleteAttribute(3)
		axios.request.mockResolvedValue({ data: { ocs: { data: { id: 1, name: 'Room', description: null, attributes: [{ attributeId: 3, value: 'x' }] } } } })
		await expect(api.createResourceType('Room', null, { 3: 'x' })).resolves.toEqual({ id: 1, name: 'Room', description: null, attributes: { 3: 'x' } })

		expect(axios.request.mock.calls.map(([config]) => [config.method, config.url, config.data])).toEqual([
			['get', '/ocs/v2.php/apps/interspace/api/v1/attributes', undefined],
			['post', '/ocs/v2.php/apps/interspace/api/v1/attributes', input],
			['put', '/ocs/v2.php/apps/interspace/api/v1/attributes/3', input],
			['delete', '/ocs/v2.php/apps/interspace/api/v1/attributes/3', undefined],
			['post', '/ocs/v2.php/apps/interspace/api/v1/resource-types', { name: 'Room', description: null, attributes: [{ attributeId: 3, value: 'x' }] }],
		])
	})

	it('converts attribute values of resources and reservations between lists and maps', async () => {
		const wire = (id: number) => ({ id, attributes: [{ attributeId: 2, value: true }, { attributeId: 5, value: 'A-1' }] })
		const values = { 2: true, 5: 'A-1' }
		axios.request.mockResolvedValueOnce({ data: { ocs: { data: [wire(1)] } } })
		await expect(api.resources()).resolves.toEqual([{ id: 1, attributes: values }])
		axios.request.mockResolvedValueOnce({ data: { ocs: { data: [wire(2)] } } })
		await expect(api.resourceTypes()).resolves.toEqual([{ id: 2, attributes: values }])
		axios.request.mockResolvedValue({ data: { ocs: { data: wire(3) } } })
		await expect(api.reservation(3)).resolves.toEqual({ id: 3, attributes: values })
		await expect(api.checkIn(3)).resolves.toEqual({ id: 3, attributes: values })

		const resource = { scheduleId: 1, name: 'Room', attributes: { 5: null } }
		// Only the fields that matter here; the client passes the rest on unchanged.
		await api.createResource(resource as unknown as Parameters<typeof api.createResource>[0])
		await api.createReservation({ attributes: { 2: false } } as unknown as Parameters<typeof api.createReservation>[0])

		expect(axios.request.mock.calls.slice(-2).map(([config]) => config.data)).toEqual([
			{ scheduleId: 1, name: 'Room', attributes: [{ attributeId: 5, value: null }] },
			{ attributes: [{ attributeId: 2, value: false }] },
		])
	})

	it('turns HTTP errors into ApiError with the server body', async () => {
		const body = { message: 'Not allowed', violations: [] }
		const response = { status: 409, statusText: 'Conflict', headers: {}, config: { headers: new AxiosHeaders() }, data: { ocs: { data: body } } }
		axios.request.mockRejectedValue(new AxiosError('Request failed', '409', undefined, undefined, response))

		const error = await api.approveReservation(5).catch((caught: unknown) => caught)
		expect(error).toBeInstanceOf(ApiError)
		expect(error).toMatchObject({ message: 'Not allowed', status: 409, body })
	})

	it('passes other failures on', async () => {
		axios.request.mockRejectedValue(new TypeError('broken'))

		await expect(api.schedules()).rejects.toThrow(TypeError)
	})
})
