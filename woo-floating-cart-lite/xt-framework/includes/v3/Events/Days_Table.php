<?php
/**
 * Daily rollups table.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Events;

use XTFW\Db\Table;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `{prefix}xtfw_event_days`: count and value per plugin, event, object and UTC day, written by the
 * daily rollup and kept after raw rows expire.
 */
class Days_Table extends Table {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'xtfw_event_days';
	}

	/**
	 * Version.
	 *
	 * @return string
	 */
	public function version() {
		return '1';
	}

	/**
	 * CREATE TABLE.
	 *
	 * @return string
	 */
	public function schema() {
		return 'CREATE TABLE ' . $this->table_name() . " (
  plugin varchar(64) NOT NULL DEFAULT '',
  event varchar(64) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  day date NOT NULL DEFAULT '1970-01-01',
  count int(10) unsigned NOT NULL DEFAULT 0,
  value decimal(18,4) NOT NULL DEFAULT 0,
  UNIQUE KEY plugin_event_object_day (plugin,event,object_id,day),
  KEY plugin_event_day (plugin,event,day)
) " . $this->charset_collate() . ';';
	}
}
