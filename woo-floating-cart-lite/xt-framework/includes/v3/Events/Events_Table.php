<?php
/**
 * Raw events table.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Events;

use XTFW\Db\Table;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `{prefix}xtfw_events`: one row per recorded event. No IP, no user agent; `session` is a
 * daily-rotated hash of the first-party `xtfw_sid` cookie.
 */
class Events_Table extends Table {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'xtfw_events';
	}

	/**
	 * Version.
	 *
	 * @return string
	 */
	public function version() {
		return '3';
	}

	/**
	 * CREATE TABLE.
	 *
	 * @return string
	 */
	public function schema() {
		return 'CREATE TABLE ' . $this->table_name() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  plugin varchar(64) NOT NULL DEFAULT '',
  event varchar(64) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  ref_id bigint(20) unsigned NOT NULL DEFAULT 0,
  value decimal(18,4) NOT NULL DEFAULT 0,
  session char(32) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
  PRIMARY KEY  (id),
  KEY plugin_event_created (plugin,event,created),
  KEY plugin_object (plugin,object_id),
  KEY session (session),
  KEY plugin_ref (plugin,ref_id),
  KEY user_id (user_id)
) " . $this->charset_collate() . ';';
	}

	/**
	 * The database refused one of the two events tables: nothing to read or roll up until the next try.
	 *
	 * @param object|null $db Database (default: global $wpdb).
	 * @return bool
	 */
	public static function storage_unavailable( $db = null ) {
		return ( new self( $db ) )->unavailable() || ( new Days_Table( $db ) )->unavailable();
	}
}
