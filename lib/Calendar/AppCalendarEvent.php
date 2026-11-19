<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Interspace contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Interspace\Calendar;

use Sabre\VObject\Component\VEvent;

/**
 * A VEVENT whose properties can also be read with array syntax ($event['UID']).
 *
 * Nextcloud's app calendar wrapper groups search results by `$object['UID']`. Plain Sabre
 * components interpret array offsets as child indexes, so this subclass maps string offsets to
 * properties and keeps integer offsets unchanged.
 */
final class AppCalendarEvent extends VEvent {
	/**
	 * @param int|string $offset a child index or a property name
	 */
	#[\Override]
	#[\ReturnTypeWillChange]
	public function offsetExists($offset) {
		return is_string($offset) ? isset($this->{$offset}) : parent::offsetExists($offset);
	}

	/**
	 * @param int|string $offset a child index or a property name
	 * @return mixed the child node, the property, or null
	 */
	#[\Override]
	#[\ReturnTypeWillChange]
	public function offsetGet($offset) {
		return is_string($offset) ? $this->{$offset} : parent::offsetGet($offset);
	}
}
