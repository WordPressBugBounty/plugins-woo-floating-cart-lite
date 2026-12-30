<?php
/**
 * Background jobs.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Jobs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Jobs on Action Scheduler (bundled with WooCommerce) in the group `xtfw-{plugin}`, falling back to
 * WP-Cron when Action Scheduler is not loaded. Hooks receive the `$args` array spread as arguments,
 * the same with both back ends.
 */
class Scheduler {

	/**
	 * Option recording when recurring jobs were last checked (at most every 12 hours per hook).
	 */
	const CHECK_OPTION = 'xtfw_jobs_checked';

	/**
	 * Action Scheduler group of a plugin.
	 *
	 * @param string $plugin Plugin slug ('framework' for the framework's own jobs).
	 * @return string
	 */
	public static function group( $plugin ) {
		return 'xtfw-' . sanitize_key( (string) $plugin );
	}

	/**
	 * Is Action Scheduler loaded and ready to take actions.
	 *
	 * @return bool
	 */
	public static function has_action_scheduler() {

		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return false;
		}

		if ( class_exists( 'ActionScheduler' ) && method_exists( 'ActionScheduler', 'is_initialized' ) ) {
			return (bool) \ActionScheduler::is_initialized();
		}

		return did_action( 'action_scheduler_init' ) > 0;
	}

	/**
	 * Run a hook once at a time.
	 *
	 * @param string $plugin Plugin slug.
	 * @param string $hook   Hook.
	 * @param array  $args   Arguments (must be JSON-serialisable: ids, not objects).
	 * @param int    $when   Unix time (default: now).
	 * @return bool
	 */
	public static function schedule( $plugin, $hook, array $args = array(), $when = 0 ) {

		$when = $when > 0 ? (int) $when : time();

		if ( self::has_action_scheduler() ) {
			return (bool) as_schedule_single_action( $when, $hook, $args, self::group( $plugin ) );
		}

		return false !== wp_schedule_single_event( $when, $hook, $args );
	}

	/**
	 * Run a hook as soon as possible in the background.
	 *
	 * @param string $plugin Plugin slug.
	 * @param string $hook   Hook.
	 * @param array  $args   Arguments.
	 * @return bool
	 */
	public static function enqueue( $plugin, $hook, array $args = array() ) {

		if ( self::has_action_scheduler() && function_exists( 'as_enqueue_async_action' ) ) {
			return (bool) as_enqueue_async_action( $hook, $args, self::group( $plugin ) );
		}

		return self::schedule( $plugin, $hook, $args, time() );
	}

	/**
	 * Make sure a recurring job exists (checked at most every 12 hours per hook).
	 *
	 * @param string $plugin   Plugin slug.
	 * @param string $hook     Hook.
	 * @param int    $interval Seconds between runs.
	 * @param array  $args     Arguments.
	 * @return bool True when the job exists or was created.
	 */
	public static function recurring( $plugin, $hook, $interval, array $args = array() ) {

		$interval = max( 60, (int) $interval );
		$checked  = get_option( self::CHECK_OPTION, array() );
		$checked  = is_array( $checked ) ? $checked : array();
		$key      = $hook . ':' . md5( (string) wp_json_encode( $args ) );
		$backend  = self::has_action_scheduler() ? 'as' : 'cron';

		if ( isset( $checked[ $key ] ) && is_array( $checked[ $key ] ) && isset( $checked[ $key ]['plugin'] ) && $checked[ $key ]['backend'] === $backend && time() - (int) $checked[ $key ]['time'] < 12 * HOUR_IN_SECONDS ) {
			return true;
		}

		if ( 'as' === $backend ) {
			$group = self::group( $plugin );
			if ( false === as_next_scheduled_action( $hook, $args, $group ) ) {
				as_schedule_recurring_action( time() + 60, $interval, $hook, $args, $group );
			}
			// A cron event left from a time without Action Scheduler would run the job twice.
			wp_clear_scheduled_hook( $hook, $args );
		} elseif ( ! wp_next_scheduled( $hook, $args ) ) {
			wp_schedule_event( time() + 60, self::cron_recurrence( $interval ), $hook, $args );
		}

		$checked[ $key ] = array(
			'time'    => time(),
			'backend' => $backend,
			'plugin'  => (string) $plugin,
		);
		update_option( self::CHECK_OPTION, $checked, true );

		return true;
	}

	/**
	 * A plugin is switched off: remove its recurring jobs, which nothing would answer any more. Jobs that
	 * run once stay, so what was waiting goes on when the plugin is switched on again.
	 *
	 * @param string $plugin Plugin slug ('framework' for the framework's own jobs).
	 * @return string[] Hooks removed.
	 */
	public static function stop_recurring( $plugin ) {

		$hooks = array();
		foreach ( (array) get_option( self::CHECK_OPTION, array() ) as $key => $job ) {
			if ( is_array( $job ) && isset( $job['plugin'] ) && $job['plugin'] === (string) $plugin ) {
				$hooks[] = substr( (string) $key, 0, (int) strrpos( (string) $key, ':' ) );
			}
		}
		$hooks = array_values( array_unique( $hooks ) );
		foreach ( $hooks as $hook ) {
			self::unschedule( $plugin, $hook );
		}

		return $hooks;
	}

	/**
	 * Remove every pending run of a hook (all arguments when `$args` is null).
	 *
	 * @param string     $plugin Plugin slug.
	 * @param string     $hook   Hook.
	 * @param array|null $args   Arguments.
	 * @return void
	 */
	public static function unschedule( $plugin, $hook, $args = null ) {

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook, null === $args ? array() : $args, self::group( $plugin ) );
		}

		if ( null === $args ) {
			wp_unschedule_hook( $hook );
		} else {
			wp_clear_scheduled_hook( $hook, $args );
		}

		$checked = get_option( self::CHECK_OPTION, array() );
		if ( is_array( $checked ) ) {
			foreach ( array_keys( $checked ) as $key ) {
				if ( 0 === strpos( $key, $hook . ':' ) ) {
					unset( $checked[ $key ] );
				}
			}
			update_option( self::CHECK_OPTION, $checked, true );
		}
	}

	/**
	 * WP-Cron recurrence for an interval: a core schedule when one matches, else `xtfw_{seconds}`
	 * (added by cron_schedules()).
	 *
	 * @param int $interval Seconds.
	 * @return string
	 */
	public static function cron_recurrence( $interval ) {

		$core = array(
			HOUR_IN_SECONDS      => 'hourly',
			12 * HOUR_IN_SECONDS => 'twicedaily',
			DAY_IN_SECONDS       => 'daily',
			WEEK_IN_SECONDS      => 'weekly',
		);

		return isset( $core[ (int) $interval ] ) ? $core[ (int) $interval ] : 'xtfw_' . (int) $interval;
	}

	/**
	 * Add `xtfw_{seconds}` schedules for every interval used through recurring() (cron_schedules filter).
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function cron_schedules( $schedules ) {

		foreach ( array( 15 * MINUTE_IN_SECONDS, 30 * MINUTE_IN_SECONDS, 6 * HOUR_IN_SECONDS ) as $seconds ) {
			$name = 'xtfw_' . $seconds;
			if ( ! isset( $schedules[ $name ] ) ) {
				$schedules[ $name ] = array(
					'interval' => $seconds,
					/* translators: %d: minutes. */
					'display'  => sprintf( __( 'Every %d minutes (XT)', 'xt-framework' ), $seconds / MINUTE_IN_SECONDS ),
				);
			}
		}

		return $schedules;
	}
}
