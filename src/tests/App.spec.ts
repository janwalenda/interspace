/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import App from '../App.vue'

describe('App', () => {
	it('renders the welcome message inside the Nextcloud app layout', () => {
		const wrapper = mount(App)

		expect(wrapper.find('#content-vue').exists()).toBe(true)
		expect(wrapper.text()).toContain('Welcome to Interspace')
	})
})
