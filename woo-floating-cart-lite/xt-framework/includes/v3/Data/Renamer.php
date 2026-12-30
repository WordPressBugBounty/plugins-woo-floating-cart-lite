<?php
/**
 * Moves a plugin's stored data from an old name prefix to a new one.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One-time move of everything a plugin stored under an old prefix: options (autoload kept),
 * cached transients (dropped), widgets and their sidebar places, user, post, term, comment, order and
 * order-item meta, shortcodes in content and block/text widgets, custom tables with their version,
 * WP-Cron events and Action Scheduler actions.
 *
 * Runs once per site (option `{id}_names`), and again in wp-admin when one of the `watch` options shows
 * up under its old name: an import of older data, such as a starter site. Every step is safe to repeat.
 *
 * Call it before the plugin's settings load:
 *
 *     \XTFW\Data\Renamer::run( array(
 *         'id'         => 'xtwl',
 *         'prefixes'   => array( 'xt' . '_wishlist' => 'xtwl' ), // Longest old prefix first.
 *         'shortcodes' => array( 'xt' . '_wishlist' => 'xtwl_wishlist' ),
 *         'tables'     => array( 'xt' . '_wishlist_items' => 'xtwl_items' ),
 *         'watch'      => array( 'xt' . '_wishlist_settings' ),
 *     ) );
 */
class Renamer {

	const VERSION = '1';

	/**
	 * Did the database refuse a step of the running move.
	 *
	 * @var bool
	 */
	protected static $failed = false;

	/**
	 * Note a refused step.
	 *
	 * @param int|bool $result Result of wpdb::query() or wpdb::update().
	 * @return int Changed rows.
	 */
	protected static function checked( $result ) {
		if ( false === $result ) {
			self::$failed = true;
		}
		return (int) $result;
	}

	/**
	 * Move the data when it still has to be.
	 *
	 * @param array $spec See the class description; `exact` (old name => new name) overrides the prefix
	 *                    rule for single option, meta and hook names.
	 * @return bool True when the move ran.
	 */
	public static function run( array $spec ) {

		$spec = array_merge(
			array(
				'id'         => '',
				'version'    => self::VERSION,
				'prefixes'   => array(),
				'exact'      => array(),
				'shortcodes' => array(),
				'tables'     => array(),
				'watch'      => array(),
			),
			$spec
		);

		if ( '' === $spec['id'] || ! $spec['prefixes'] ) {
			return false;
		}

		$flag = $spec['id'] . '_names';
		if ( get_option( $flag, '' ) === (string) $spec['version'] && ! self::reappeared( $spec['watch'] ) ) {
			return false;
		}

		// The database refused a step a moment ago: every step is safe to repeat, but not on every request.
		if ( get_transient( $flag . '_retry' ) ) {
			return false;
		}

		self::$failed = false;

		$changed  = self::tables( $spec['tables'] );
		$changed += self::options( $spec );
		$changed += self::meta( $spec );
		$changed += self::shortcodes( $spec['shortcodes'] );
		$changed += self::cron( $spec );
		$changed += self::actions( $spec );

		// Done only when the database took every step; otherwise the move runs again in a few minutes.
		if ( self::$failed ) {
			set_transient( $flag . '_retry', 1, 5 * MINUTE_IN_SECONDS );
		} else {
			update_option( $flag, (string) $spec['version'], true );
		}

		// Meta, content and actions changed behind the object cache.
		if ( $changed && function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}

		return true;
	}

	/**
	 * New name of a stored name, or '' when it isn't one of the old ones.
	 *
	 * @param string $name Name.
	 * @param array  $spec Spec.
	 * @return string
	 */
	public static function rename( $name, array $spec ) {

		$name = (string) $name;

		if ( isset( $spec['exact'][ $name ] ) ) {
			return (string) $spec['exact'][ $name ];
		}

		foreach ( $spec['prefixes'] as $old => $new ) {
			if ( $name === $old || 0 === strpos( $name, rtrim( $old, '_' ) . '_' ) ) {
				return $new . substr( $name, strlen( $old ) );
			}
		}

		return '';
	}

	/**
	 * Is one of the watched options back under its old name? Only asked in wp-admin and WP-CLI.
	 *
	 * @param string[] $names Old option names.
	 * @return bool
	 */
	protected static function reappeared( array $names ) {

		if ( ! is_admin() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}

		foreach ( $names as $name ) {
			if ( null !== get_option( $name, null ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Options, transients, widgets.
	 *
	 * @param array $spec Spec.
	 * @return int Changes.
	 */
	protected static function options( array $spec ) {

		global $wpdb;

		$changed = 0;
		$olds    = array_merge( array_keys( $spec['prefixes'] ), array_keys( $spec['exact'] ) );

		foreach ( array_unique( $olds ) as $old ) {

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data move.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $old ) . '%' ) );
			foreach ( $rows as $row ) {
				$new = self::rename( $row->option_name, $spec );
				if ( '' === $new || $new === $row->option_name ) {
					continue;
				}
				update_option( $new, maybe_unserialize( $row->option_value ), in_array( (string) $row->autoload, array( 'no', 'off', 'auto-off' ), true ) ? false : true );
				delete_option( $row->option_name );
				++$changed;
			}

			foreach ( array( '_transient_', '_transient_timeout_' ) as $lead ) {
				$names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $lead . $old ) . '%' ) );
				foreach ( $names as $name ) {
					if ( '' !== self::rename( substr( (string) $name, strlen( $lead ) ), $spec ) ) {
						delete_option( $name );
					}
				}
			}

			$widgets = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'widget_' . $old ) . '%' ) );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			foreach ( $widgets as $name ) {
				$base = substr( (string) $name, strlen( 'widget_' ) );
				$new  = self::rename( $base, $spec );
				if ( '' !== $new && $new !== $base ) {
					update_option( 'widget_' . $new, get_option( $name ) );
					delete_option( $name );
					self::sidebars( $base, $new );
					++$changed;
				}
			}
		}

		return $changed;
	}

	/**
	 * Keep a renamed widget's places in the sidebars.
	 *
	 * @param string $from Old widget id base.
	 * @param string $to   New widget id base.
	 * @return void
	 */
	protected static function sidebars( $from, $to ) {

		$sidebars = get_option( 'sidebars_widgets' );
		if ( ! is_array( $sidebars ) ) {
			return;
		}

		foreach ( $sidebars as $area => $widgets ) {
			foreach ( is_array( $widgets ) ? $widgets : array() as $i => $id ) {
				if ( is_string( $id ) && preg_match( '/^' . preg_quote( $from, '/' ) . '-(\d+)$/', $id, $m ) ) {
					$sidebars[ $area ][ $i ] = $to . '-' . $m[1];
				}
			}
		}

		update_option( 'sidebars_widgets', $sidebars );
	}

	/**
	 * Meta keys: `old…`, `_old…` and, for users, `{site prefix}old…`.
	 *
	 * @param array $spec Spec.
	 * @return int Changes.
	 */
	protected static function meta( array $spec ) {

		global $wpdb;

		$tables = array(
			$wpdb->postmeta                              => array( '', '_' ),
			$wpdb->termmeta                              => array( '', '_' ),
			$wpdb->commentmeta                           => array( '', '_' ),
			$wpdb->usermeta                              => array( '', '_', $wpdb->get_blog_prefix() ),
			$wpdb->prefix . 'woocommerce_order_itemmeta' => array( '', '_' ),
			$wpdb->prefix . 'wc_orders_meta'             => array( '', '_' ),
		);

		$changed = 0;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time data move.
		foreach ( $tables as $table => $leads ) {
			if ( 0 === strpos( $table, $wpdb->prefix . 'w' ) && ! self::has_table( $table ) ) {
				continue;
			}
			foreach ( $leads as $lead ) {
				foreach ( array_unique( array_merge( array_keys( $spec['prefixes'] ), array_keys( $spec['exact'] ) ) ) as $old ) {
					$keys = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT meta_key FROM %i WHERE meta_key LIKE %s', $table, $wpdb->esc_like( $lead . $old ) . '%' ) );
					foreach ( $keys as $key ) {
						$new = self::rename( substr( (string) $key, strlen( $lead ) ), $spec );
						if ( '' !== $new && $lead . $new !== $key ) {
							$changed += self::checked( $wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_key = %s WHERE meta_key = %s', $table, $lead . $new, $key ) ) );
						}
					}
				}
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key

		return $changed;
	}

	/**
	 * Rename shortcodes in a text: `[old …]`, `[old]`, `[/old]`.
	 *
	 * @param string $text Text.
	 * @param array  $map  Old tag => new tag.
	 * @return string
	 */
	public static function replace_shortcodes( $text, array $map ) {

		foreach ( $map as $old => $new ) {
			$text = preg_replace( '/\[(\/?)' . preg_quote( $old, '/' ) . '(?=[\s\]\/])/', '[$1' . $new, (string) $text );
		}

		return (string) $text;
	}

	/**
	 * Shortcodes in content (posts, templates, reusable blocks) and in block, text and HTML widgets.
	 *
	 * @param array $map Old tag => new tag.
	 * @return int Changes.
	 */
	protected static function shortcodes( array $map ) {

		global $wpdb;

		$changed = 0;

		foreach ( array_keys( $map ) as $old ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data move.
			$posts = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_content LIKE %s", '%' . $wpdb->esc_like( '[' . $old ) . '%' ) );
			foreach ( $posts as $post ) {
				$content = self::replace_shortcodes( $post->post_content, $map );
				if ( $content !== $post->post_content ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- No revision, no modified date: only a tag's name changes.
					self::checked( $wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => (int) $post->ID ) ) );
					++$changed;
				}
			}
		}

		foreach ( $map ? array( 'widget_block', 'widget_text', 'widget_custom_html' ) : array() as $option ) {
			$widgets = get_option( $option );
			if ( ! is_array( $widgets ) ) {
				continue;
			}
			$before = $widgets;
			array_walk_recursive(
				$widgets,
				static function ( &$value ) use ( $map ) {
					if ( is_string( $value ) && false !== strpos( $value, '[' ) ) {
						$value = Renamer::replace_shortcodes( $value, $map );
					}
				}
			);
			if ( $before !== $widgets ) {
				update_option( $option, $widgets );
				++$changed;
			}
		}

		return $changed;
	}

	/**
	 * Does a table exist.
	 *
	 * @param string $table Full name.
	 * @return bool
	 */
	protected static function has_table( $table ) {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data move.
		return 0 === strcasecmp( (string) $table, (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) );
	}

	/**
	 * Custom tables and their installed version. An empty table already created under the new name gives
	 * way to the old one with the data.
	 *
	 * @param array $map Old name => new name, without the site prefix.
	 * @return int Changes.
	 */
	protected static function tables( array $map ) {

		global $wpdb;

		$changed = 0;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time data move.
		foreach ( $map as $old => $new ) {

			$from = $wpdb->prefix . $old;
			$to   = $wpdb->prefix . $new;

			if ( ! self::has_table( $from ) ) {
				continue;
			}

			if ( self::has_table( $to ) ) {
				if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $to ) ) ) {
					continue; // Both hold data: never drop either.
				}
				if ( false === $wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $to ) ) ) {
					self::$failed = true;
					continue;
				}
				delete_option( 'xtfw_table_' . $new . '_version' ); // It isn't there any more, whatever comes next.
			}

			if ( false === $wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $from, $to ) ) ) {
				self::$failed = true;
				continue;
			}
			++$changed;

			$version = get_option( 'xtfw_table_' . $old . '_version', false );
			if ( false !== $version ) {
				update_option( 'xtfw_table_' . $new . '_version', $version, true );
				delete_option( 'xtfw_table_' . $old . '_version' );
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

		return $changed;
	}

	/**
	 * WP-Cron events keep their time, schedule and arguments under the new hook name.
	 *
	 * @param array $spec Spec.
	 * @return int Changes.
	 */
	protected static function cron( array $spec ) {

		$changed = 0;
		$crons   = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();

		foreach ( is_array( $crons ) ? $crons : array() as $time => $hooks ) {
			foreach ( is_array( $hooks ) ? $hooks : array() as $hook => $events ) {
				$new = self::rename( $hook, $spec );
				if ( '' === $new || $new === $hook ) {
					continue;
				}
				foreach ( (array) $events as $event ) {
					$args = isset( $event['args'] ) ? (array) $event['args'] : array();
					wp_unschedule_event( (int) $time, $hook, $args );
					if ( ! wp_next_scheduled( $new, $args ) ) {
						if ( ! empty( $event['schedule'] ) ) {
							wp_schedule_event( (int) $time, $event['schedule'], $new, $args );
						} else {
							wp_schedule_single_event( (int) $time, $new, $args );
						}
					}
					++$changed;
				}
			}
		}

		return $changed;
	}

	/**
	 * Action Scheduler actions (waiting and past ones) move to the new hook name.
	 *
	 * @param array $spec Spec.
	 * @return int Changes.
	 */
	protected static function actions( array $spec ) {

		global $wpdb;

		$table = $wpdb->prefix . 'actionscheduler_actions';
		if ( ! self::has_table( $table ) ) {
			return 0;
		}

		$changed = 0;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data move.
		foreach ( array_keys( $spec['prefixes'] + $spec['exact'] ) as $old ) {
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT hook FROM %i WHERE hook LIKE %s', $table, $wpdb->esc_like( $old ) . '%' ) ) as $hook ) {
				$new = self::rename( $hook, $spec );
				if ( '' !== $new && $new !== $hook ) {
					$changed += self::checked( $wpdb->query( $wpdb->prepare( 'UPDATE %i SET hook = %s WHERE hook = %s', $table, $new, $hook ) ) );
				}
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return $changed;
	}
}
