<?php
/**
 * A calendar at a service.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Connect;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What Google, Microsoft and CalDAV calendars have in common. Times are Unix times.
 *
 * An entry of ours carries a mark (a text we choose), so it never comes back as busy time.
 */
interface Calendar {

	/**
	 * Calendars of this account.
	 *
	 * @return array[]|\WP_Error Each `id`, `title`, `write` (bool), `main` (bool).
	 */
	public function calendars();

	/**
	 * What is in some calendars.
	 *
	 * @param string[] $ids  Calendars to read.
	 * @param int      $from Unix time.
	 * @param int      $to   Unix time.
	 * @return array|\WP_Error `busy`: each `uid`, `start`, `end`, `title`, `all_day`, `first`, `last` (dates of an all-day entry; the last one is the day after). `ours`: each `id`, `calendar`, `mark`, `start`, `end`, `etag`. Never a part: when one calendar cannot be read, an error.
	 */
	public function read( array $ids, $from, $to );

	/**
	 * Make or change an entry of ours.
	 *
	 * @param string $calendar Calendar.
	 * @param array  $event    `mark` (stable), `start`, `end`, `tz`, `title`, `text`, `place`, `meet` (bool: with a video call), `round` (int: higher when it must be made anew).
	 * @param array  $known    `id`, `etag` of the last time; `force` (bool: ours wins over a change somebody made there).
	 * @return array|\WP_Error `id`, `etag`, `url`, `join`, `pending` (the call is still being made). Errors `changed`, `gone`.
	 */
	public function put( $calendar, array $event, array $known = array() );

	/**
	 * Remove an entry of ours.
	 *
	 * @param string $calendar Calendar.
	 * @param string $id       Entry.
	 * @return true|\WP_Error True also when it was gone already.
	 */
	public function drop( $calendar, $id );

	/**
	 * Make a calendar for our entries.
	 *
	 * @param string $title Title.
	 * @param string $tz    Zone.
	 * @return string|\WP_Error Its id.
	 */
	public function make( $title, $tz );
}
