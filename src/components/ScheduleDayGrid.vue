<!--
  - SPDX-FileCopyrightText: 2026 Interspace contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { Occupancy, Resource } from '../api/types.ts'
import type { DayGrid, GridCell } from '../schedule/grid.ts'

import { mdiCancel, mdiClockOutline } from '@mdi/js'
import { t } from '@nextcloud/l10n'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { formatDay, formatTime } from '../utils/dates.ts'

const props = defineProps<{
	grid: DayGrid
	timeZone: string
}>()

const emit = defineEmits<{
	select: [reservation: Occupancy]
	book: [resource: Resource, start: string, end: string]
}>()

/**
 * Clock time in the schedule time zone.
 *
 * @param iso ISO 8601 instant
 */
function time(iso: string): string {
	return formatTime(iso, props.timeZone)
}

/**
 * Accessible description of a cell for screen readers.
 *
 * @param resource resource of the row
 * @param cell cell to describe
 */
function cellLabel(resource: Resource, cell: GridCell): string {
	const range = `${time(cell.start)} – ${time(cell.end)}`
	switch (cell.kind) {
		case 'booked':
			return cell.reservation?.title
				? t('interspace', '{resource}, {range}: {title}', { resource: resource.name, range, title: cell.reservation.title })
				+ (cell.reservation.status === 'pending' ? ` (${t('interspace', 'pending approval')})` : '')
				: t('interspace', '{resource}, {range}: reserved', { resource: resource.name, range })
					+ (cell.reservation?.status === 'pending' ? ` (${t('interspace', 'pending approval')})` : '')
		case 'blackout':
			return t('interspace', '{resource}, {range}: not available ({title})', { resource: resource.name, range, title: cell.blackout?.title ?? '' })
		case 'free':
			return t('interspace', 'Book {resource}, {range}', { resource: resource.name, range })
		case 'closed':
			return t('interspace', '{resource}, {range}: not bookable', { resource: resource.name, range })
		case 'unavailable':
			return t('interspace', '{resource}, {range}: you cannot book this resource', { resource: resource.name, range })
		case 'past':
			return t('interspace', '{resource}, {range}: in the past', { resource: resource.name, range })
	}
	return range
}
</script>

<template>
	<section class="day-grid" :aria-label="formatDay(grid.date)">
		<h3 class="day-grid__date">
			{{ formatDay(grid.date) }}
		</h3>
		<p v-if="grid.columns.length === 0" class="day-grid__closed">
			{{ t('interspace', 'No bookable times on this day') }}
		</p>
		<div v-else class="day-grid__scroller">
			<table class="day-grid__table" :style="{ '--interspace-slots': grid.columns.length }">
				<thead>
					<tr>
						<th scope="col" class="day-grid__resource-header">
							{{ t('interspace', 'Resource') }}
						</th>
						<th
							v-for="column in grid.columns"
							:key="column.start"
							scope="col"
							class="day-grid__time"
							:title="column.label ?? undefined">
							{{ time(column.start) }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="row in grid.rows" :key="row.resource.id">
						<th scope="row" class="day-grid__resource">
							<span
								class="day-grid__color"
								:style="{ backgroundColor: row.resource.color ?? 'var(--color-primary-element)' }"
								aria-hidden="true" />
							<span class="day-grid__resource-name">{{ row.resource.name }}</span>
						</th>
						<td
							v-for="cell in row.cells"
							:key="cell.start"
							:colspan="cell.span"
							class="day-grid__cell"
							:class="[`day-grid__cell--${cell.kind}`, { 'day-grid__cell--pending': cell.reservation?.status === 'pending' }]">
							<button
								v-if="cell.kind === 'booked' && cell.reservation"
								type="button"
								class="day-grid__booking"
								:aria-label="cellLabel(row.resource, cell)"
								:title="cellLabel(row.resource, cell)"
								@click="emit('select', cell.reservation)">
								<NcIconSvgWrapper
									v-if="cell.reservation.status === 'pending'"
									:path="mdiClockOutline"
									:size="16"
									:name="t('interspace', 'Pending approval')"
									class="day-grid__booking-icon" />
								<span class="day-grid__booking-title">{{ cell.reservation.title ?? t('interspace', 'Reserved') }}</span>
							</button>
							<button
								v-else-if="cell.kind === 'free'"
								type="button"
								class="day-grid__free"
								:aria-label="cellLabel(row.resource, cell)"
								@click="emit('book', row.resource, cell.start, cell.end)" />
							<span
								v-else-if="cell.kind === 'blackout'"
								class="day-grid__blackout"
								:title="cellLabel(row.resource, cell)"
								:aria-label="cellLabel(row.resource, cell)"
								role="img">
								<NcIconSvgWrapper :path="mdiCancel" :size="16" class="day-grid__booking-icon" />
								<span class="day-grid__booking-title">{{ cell.blackout?.title }}</span>
							</span>
							<span
								v-else
								class="day-grid__inactive"
								:aria-label="cellLabel(row.resource, cell)"
								role="img" />
						</td>
					</tr>
				</tbody>
			</table>
		</div>
	</section>
</template>

<style scoped>
.day-grid {
	margin-block-end: calc(var(--default-grid-baseline) * 6);
}

.day-grid__date {
	margin-block: 0 calc(var(--default-grid-baseline) * 2);
	font-size: var(--font-size-large, 1.1em);
}

.day-grid__closed {
	color: var(--color-text-maxcontrast);
}

.day-grid__scroller {
	overflow-x: auto;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.day-grid__table {
	/* Equal slot columns; the table grows beyond the viewport and scrolls horizontally. */
	table-layout: fixed;
	border-collapse: collapse;
	width: max(100%, calc(var(--interspace-resource-column) + var(--interspace-slots) * var(--interspace-slot-column)));
	--interspace-resource-column: 200px;
	--interspace-slot-column: 88px;
}

@media (max-width: 512px) {
	.day-grid__table {
		--interspace-resource-column: 128px;
		--interspace-slot-column: 76px;
	}
}

.day-grid__resource-header,
.day-grid__resource {
	position: sticky;
	inset-inline-start: 0;
	z-index: 1;
	width: var(--interspace-resource-column);
	padding-inline: calc(var(--default-grid-baseline) * 3);
	border-inline-end: 1px solid var(--color-border);
	background-color: var(--color-main-background);
	text-align: start;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

.day-grid__resource {
	font-weight: normal;
}

.day-grid__color {
	display: inline-block;
	width: 10px;
	height: 10px;
	border-radius: 50%;
	margin-inline-end: calc(var(--default-grid-baseline) * 2);
}

.day-grid__time {
	padding: calc(var(--default-grid-baseline) * 2) var(--default-grid-baseline);
	border-block-end: 1px solid var(--color-border);
	color: var(--color-text-maxcontrast);
	font-weight: normal;
	text-align: center;
	white-space: nowrap;
}

.day-grid__cell {
	height: calc(var(--default-clickable-area) + 4px);
	padding: 2px;
	border-block-start: 1px solid var(--color-border);
	border-inline-start: 1px solid var(--color-border);
}

.day-grid__cell--blackout {
	background: repeating-linear-gradient(135deg, var(--color-error-hover, var(--color-background-darker)), var(--color-error-hover, var(--color-background-darker)) 6px, var(--color-main-background) 6px, var(--color-main-background) 12px);
}

.day-grid__blackout {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
	height: 100%;
	padding-inline: calc(var(--default-grid-baseline) * 2);
	overflow: hidden;
	color: var(--color-main-text);
	font-weight: bold;
}

.day-grid__cell--closed,
.day-grid__cell--unavailable,
.day-grid__cell--past {
	background: repeating-linear-gradient(135deg, var(--color-background-dark), var(--color-background-dark) 6px, var(--color-main-background) 6px, var(--color-main-background) 12px);
}

/* Nextcloud's base styles colour raw buttons on hover and focus; every state is set explicitly. */
.day-grid__free,
.day-grid__booking {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
	box-sizing: border-box;
	width: 100%;
	height: var(--default-clickable-area);
	min-height: 0;
	margin: 0;
	padding: 0 calc(var(--default-grid-baseline) * 2);
	border: none;
	border-radius: var(--border-radius-element, var(--border-radius));
	cursor: pointer;
}

.day-grid__free,
.day-grid__free:active {
	background-color: transparent;
}

.day-grid__free:hover,
.day-grid__free:focus-visible {
	background-color: var(--color-primary-element-light);
}

.day-grid__booking,
.day-grid__booking:active {
	background-color: var(--color-primary-element);
	color: var(--color-primary-element-text);
	text-align: start;
	overflow: hidden;
}

.day-grid__booking:hover,
.day-grid__booking:focus-visible {
	background-color: var(--color-primary-element-hover);
	color: var(--color-primary-element-text);
}

.day-grid__cell--pending .day-grid__booking,
.day-grid__cell--pending .day-grid__booking:active {
	background-color: var(--color-warning);
	color: var(--color-warning-text, var(--color-main-text));
}

.day-grid__cell--pending .day-grid__booking:hover,
.day-grid__cell--pending .day-grid__booking:focus-visible {
	background-color: var(--color-warning-hover, var(--color-warning));
	color: var(--color-warning-text, var(--color-main-text));
}

/* Decorative status icon: drop the clickable-area minimum size of Nextcloud's icon wrapper. */
.day-grid__booking .day-grid__booking-icon {
	display: inline-flex;
	flex-shrink: 0;
	width: 16px;
	height: 16px;
	min-width: 0;
	min-height: 0;
}

.day-grid__booking-title {
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
	font-weight: bold;
}

.day-grid__free:focus-visible,
.day-grid__booking:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
}
</style>
