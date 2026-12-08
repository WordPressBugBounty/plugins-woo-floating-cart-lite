<?php
/**
 * Tools → Site Health integration.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Health;

use XTFW\Core\Framework;
use XTFW\Core\Services;
use XTFW\Dashboard\Dashboard;
use XTFW\Emails\Tracking;
use XTFW\Events\Events_Table;
use XTFW\Jobs\Scheduler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every Framework 3 plugin's status checks (XTFW\Admin\Status plus the plugin's own through
 * `xtfw_status_checks`) become one direct Site Health test per plugin ("XT <name>: …"), and the
 * plugin's facts a section of the Info tab. Nothing runs outside Site Health: the callbacks are
 * only called by the Site Health screen, its REST routes and WordPress's weekly scheduled check.
 */
class Site_Health {

	/**
	 * Services resolver: callable returning `array( slug => Services )`.
	 *
	 * @var callable
	 */
	protected $plugins;

	/**
	 * Database.
	 *
	 * @var object|null
	 */
	protected $db;

	/**
	 * Constructor.
	 *
	 * @param callable|null $plugins Services resolver (default: Framework::services()).
	 * @param object|null   $db      Database.
	 */
	public function __construct( $plugins = null, $db = null ) {
		$this->plugins = is_callable( $plugins ) ? $plugins : array( Framework::class, 'services' );
		$this->db      = $db;
	}

	/**
	 * Add the filters.
	 *
	 * @return void
	 */
	public function hooks() {
		add_filter( 'site_status_tests', array( $this, 'tests' ) );
		add_filter( 'debug_information', array( $this, 'debug_information' ) );
	}

	/**
	 * Loaded v3 plugins.
	 *
	 * @return Services[]
	 */
	protected function plugins() {
		$plugins = call_user_func( $this->plugins );
		return is_array( $plugins ) ? $plugins : array();
	}

	/**
	 * "XT <name>" without doubling the prefix.
	 *
	 * @param string $name Plugin name.
	 * @return string
	 */
	public static function display_name( $name ) {
		$name = trim( (string) $name );
		return 0 === stripos( $name, 'XT ' ) ? $name : 'XT ' . $name;
	}

	/**
	 * The plugin's Tools route in its admin app.
	 *
	 * @param Services $services Services.
	 * @return string
	 */
	public static function tools_url( Services $services ) {
		return add_query_arg( array( 'page' => $services->plugin()->menu_slug() ), admin_url( 'admin.php' ) ) . '#/tools';
	}

	/**
	 * Add one direct test per plugin (site_status_tests).
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public function tests( $tests ) {

		$tests = is_array( $tests ) ? $tests : array();

		foreach ( $this->plugins() as $slug => $services ) {
			$tests['direct'][ 'xtfw_' . str_replace( '-', '_', sanitize_key( $slug ) ) ] = array(
				'label' => self::display_name( $services->plugin()->name() ),
				'test'  => function () use ( $services ) {
					return self::result(
						$services->plugin()->slug(),
						$services->plugin()->name(),
						$services->status()->checks(),
						self::tools_url( $services )
					);
				},
			);
		}

		return $tests;
	}

	/**
	 * Site Health status of a check status.
	 *
	 * @param string $status ok|warn|error.
	 * @return string good|recommended|critical
	 */
	public static function map_status( $status ) {
		if ( 'error' === $status ) {
			return 'critical';
		}
		return 'warn' === $status ? 'recommended' : 'good';
	}

	/**
	 * A Site Health test result from a plugin's checks.
	 *
	 * @param string  $slug      Plugin slug.
	 * @param string  $name      Plugin name.
	 * @param array[] $checks    `{ id, label, status: ok|warn|error, detail, action? }`.
	 * @param string  $tools_url The plugin's Tools route.
	 * @return array `{ label, status, badge, description, actions, test }`.
	 */
	public static function result( $slug, $name, array $checks, $tools_url ) {

		$rank     = array(
			'good'        => 0,
			'recommended' => 1,
			'critical'    => 2,
		);
		$status   = 'good';
		$problems = array();
		$passing  = array();
		$links    = array();

		foreach ( $checks as $check ) {

			if ( ! is_array( $check ) || ! isset( $check['label'] ) ) {
				continue;
			}

			$mapped = self::map_status( isset( $check['status'] ) ? $check['status'] : 'ok' );

			if ( $rank[ $mapped ] > $rank[ $status ] ) {
				$status = $mapped;
			}

			$line = '<li><strong>' . esc_html( $check['label'] ) . '</strong>' . ( ! empty( $check['detail'] ) ? ': ' . esc_html( $check['detail'] ) : '' ) . '</li>';

			if ( 'good' === $mapped ) {
				$passing[] = $line;
				continue;
			}

			$problems[] = $line;

			if ( ! empty( $check['action']['url'] ) && ! empty( $check['action']['label'] ) ) {
				$links[ (string) $check['action']['url'] ] = '<a href="' . esc_url( $check['action']['url'] ) . '">' . esc_html( $check['action']['label'] ) . '</a>';
			}
		}

		$title = self::display_name( $name );

		if ( 'good' === $status ) {
			/* translators: %s: plugin name such as "XT Wishlist". */
			$label = sprintf( __( '%s: setup checks pass', 'xt-framework' ), $title );
		} elseif ( 'critical' === $status ) {
			/* translators: %s: plugin name. */
			$label = sprintf( __( '%s: a setup problem needs fixing', 'xt-framework' ), $title );
		} else {
			/* translators: %s: plugin name. */
			$label = sprintf( __( '%s: setup checks need attention', 'xt-framework' ), $title );
		}

		$description = '<p>' . esc_html(
			$problems
				? __( 'These checks found something to look at:', 'xt-framework' )
				: __( 'Everything this plugin needs is in place.', 'xt-framework' )
		) . '</p>';

		if ( $problems ) {
			$description .= '<ul>' . implode( '', $problems ) . '</ul>';
		}

		if ( $passing ) {
			$description .= '<p>' . esc_html__( 'Passing:', 'xt-framework' ) . '</p><ul>' . implode( '', $passing ) . '</ul>';
		}

		$actions = '<p><a href="' . esc_url( $tools_url ) . '">' . esc_html__( 'Open the plugin\'s Tools', 'xt-framework' ) . '</a></p>';

		if ( $links ) {
			$actions .= '<p>' . implode( ' | ', $links ) . '</p>';
		}

		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'XT plugins', 'xt-framework' ),
				'color' => 'critical' === $status ? 'red' : ( 'recommended' === $status ? 'orange' : 'blue' ),
			),
			'description' => $description,
			'actions'     => $actions,
			'test'        => 'xtfw_' . str_replace( '-', '_', sanitize_key( $slug ) ),
		);
	}

	// ----- Info tab. -----

	/**
	 * Add one section per plugin (debug_information).
	 *
	 * @param array $info Sections.
	 * @return array
	 */
	public function debug_information( $info ) {

		$info = is_array( $info ) ? $info : array();

		foreach ( $this->plugins() as $slug => $services ) {
			$info[ 'xtfw-' . sanitize_key( $slug ) ] = self::section( $this->facts( $services ) );
		}

		return $info;
	}

	/**
	 * Facts about a plugin (runs the only queries of this class: the events row count and pending jobs).
	 *
	 * @param Services $services Services.
	 * @return array
	 */
	public function facts( Services $services ) {

		$plugin    = $services->plugin();
		$schema    = $services->schema();
		$framework = class_exists( Dashboard::class ) ? Dashboard::framework_info() : array(
			'version' => defined( 'XTFW_VERSION' ) ? XTFW_VERSION : '',
			'plugin'  => '',
		);
		$core      = $plugin->core();
		$licence   = $core ? Dashboard::licence( $core ) : array(
			'state'   => $services->gate()->is_pro() ? 'active' : 'free',
			'expires' => null,
		);

		$tracked = array();
		foreach ( $schema->emails() as $id => $email ) {
			if ( Tracking::enabled( $plugin->slug(), $id, $email ) ) {
				$tracked[] = (string) $id;
			}
		}

		return array(
			'slug'              => $plugin->slug(),
			'name'              => $plugin->name(),
			'version'           => $plugin->version(),
			'framework_version' => (string) $framework['version'],
			'framework_plugin'  => (string) $framework['plugin'],
			'tier'              => $services->gate()->tier(),
			'licence'           => $licence,
			'modules'           => $services->modules()->states(),
			'storage'           => (string) $schema->storage()['type'],
			'events'            => isset( Framework::with_events()[ $plugin->slug() ] ) ? $this->event_rows( $plugin->slug() ) : null,
			'jobs'              => $this->pending_jobs( $plugin->slug() ),
			'emails'            => array_keys( $schema->emails() ),
			'tracked'           => $tracked,
		);
	}

	/**
	 * Raw event rows of a plugin (null when the table is not installed).
	 *
	 * @param string $slug Plugin slug.
	 * @return int|null
	 */
	protected function event_rows( $slug ) {

		$table = new Events_Table( $this->db );

		if ( '' === $table->installed_version() ) {
			return null;
		}

		$db = $this->db ? $this->db : $GLOBALS['wpdb'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Framework table, Site Health only.
		$count = $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM ' . $table->table_name() . ' WHERE plugin = %s', $slug ) );

		return null === $count ? null : (int) $count;
	}

	/**
	 * Pending background jobs of a plugin (Action Scheduler group), null without Action Scheduler.
	 *
	 * @param string $slug Plugin slug.
	 * @return int|null
	 */
	protected function pending_jobs( $slug ) {

		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return null;
		}

		$ids = as_get_scheduled_actions(
			array(
				'group'    => Scheduler::group( $slug ),
				'status'   => 'pending',
				'per_page' => 1000,
			),
			'ids'
		);

		return is_array( $ids ) ? count( $ids ) : null;
	}

	/**
	 * A debug_information section from facts.
	 *
	 * @param array $facts From facts().
	 * @return array `{ label, description, fields: { key: { label, value, debug } } }`.
	 */
	public static function section( array $facts ) {

		$on  = array();
		$off = array();

		foreach ( (array) $facts['modules'] as $id => $state ) {
			if ( $state ) {
				$on[] = (string) $id;
			} else {
				$off[] = (string) $id;
			}
		}

		$licence = (array) $facts['licence'];
		$state   = isset( $licence['state'] ) ? (string) $licence['state'] : 'free';
		$expires = ! empty( $licence['expires'] ) ? (string) $licence['expires'] : '';

		$fields = array(
			'version'        => array(
				'label' => __( 'Plugin version', 'xt-framework' ),
				'value' => (string) $facts['version'],
			),
			'framework'      => array(
				'label' => __( 'XT Framework', 'xt-framework' ),
				/* translators: 1: framework version, 2: plugin that bundles the running copy. */
				'value' => '' !== $facts['framework_plugin'] ? sprintf( __( '%1$s (running copy from %2$s)', 'xt-framework' ), $facts['framework_version'], $facts['framework_plugin'] ) : (string) $facts['framework_version'],
				'debug' => $facts['framework_version'] . ( '' !== $facts['framework_plugin'] ? ' (' . $facts['framework_plugin'] . ')' : '' ),
			),
			'licence'        => array(
				'label' => __( 'Licence', 'xt-framework' ),
				'value' => $state . ( '' !== $expires ? ' (' . $expires . ')' : '' ) . ' / ' . $facts['tier'],
			),
			'modules_on'     => array(
				'label' => __( 'Modules on', 'xt-framework' ),
				'value' => $on ? implode( ', ', $on ) : __( 'None', 'xt-framework' ),
				'debug' => $on ? implode( ', ', $on ) : 'none',
			),
			'modules_off'    => array(
				'label' => __( 'Modules off', 'xt-framework' ),
				'value' => $off ? implode( ', ', $off ) : __( 'None', 'xt-framework' ),
				'debug' => $off ? implode( ', ', $off ) : 'none',
			),
			'storage'        => array(
				'label' => __( 'Settings storage', 'xt-framework' ),
				'value' => (string) $facts['storage'],
			),
			'events'         => array(
				'label' => __( 'Event rows', 'xt-framework' ),
				'value' => null === $facts['events'] ? __( 'Not recording events', 'xt-framework' ) : number_format_i18n( (int) $facts['events'] ),
				'debug' => null === $facts['events'] ? 'none' : (int) $facts['events'],
			),
			'jobs'           => array(
				'label' => __( 'Scheduled jobs pending', 'xt-framework' ),
				'value' => null === $facts['jobs'] ? __( 'Action Scheduler not loaded', 'xt-framework' ) : ( $facts['jobs'] >= 1000 ? '1000+' : (string) (int) $facts['jobs'] ),
				'debug' => null === $facts['jobs'] ? 'n/a' : (int) $facts['jobs'],
			),
			'email_tracking' => array(
				'label' => __( 'Email open/click tracking', 'xt-framework' ),
				'value' => $facts['tracked'] ? implode( ', ', $facts['tracked'] ) : __( 'Off', 'xt-framework' ),
				'debug' => $facts['tracked'] ? implode( ', ', $facts['tracked'] ) : 'off',
			),
		);

		if ( ! $facts['emails'] ) {
			unset( $fields['email_tracking'] );
		}

		return array(
			'label'       => self::display_name( $facts['name'] ),
			/* translators: %s: plugin slug. */
			'description' => sprintf( __( 'Framework 3 plugin %s.', 'xt-framework' ), $facts['slug'] ),
			'fields'      => $fields,
		);
	}
}
