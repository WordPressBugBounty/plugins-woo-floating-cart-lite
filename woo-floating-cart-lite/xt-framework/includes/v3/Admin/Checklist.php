<?php
/**
 * "Get started" checklist of a Framework 3 plugin.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Admin;

use XTFW\Core\Services;
use XTFW\Rest\Controller;
use XTFW\Settings\Conditions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves the schema's `checklist[]` items (done or not) and stores the per-user dismissal.
 *
 * - A `done_if.field` item is done when its condition (show_if semantics, XTFW\Settings\Conditions)
 *   holds for the stored values (Store::values(), defaults included).
 * - A `done_if.callback` item calls the callable with the plugin's XTFW\Core\Services and casts the
 *   result to bool. A callable that does not exist (yet) or throws counts as not done.
 * - Dismissal is per user: user meta `xtfw_checklist_dismissed` holds the dismissed plugin slugs.
 *
 * Route: `POST /xtfw/v1/{plugin}/checklist/dismiss` `{ undo?: bool }` → `{ dismissed: bool }`,
 * same capability as the plugin's other routes.
 */
class Checklist {

	/**
	 * User meta key: list of plugin slugs whose checklist the user dismissed.
	 */
	const META = 'xtfw_checklist_dismissed';

	/**
	 * Services.
	 *
	 * @var Services
	 */
	protected $services;

	/**
	 * Constructor.
	 *
	 * @param Services $services Services.
	 */
	public function __construct( Services $services ) {
		$this->services = $services;
	}

	/**
	 * Register `POST /{plugin}/checklist/dismiss`.
	 *
	 * @return void
	 */
	public function register_routes() {

		register_rest_route(
			Controller::NAMESPACE_V1,
			'/' . $this->services->plugin()->slug() . '/checklist/dismiss',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'dismiss' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(
						'undo' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
	}

	/**
	 * Permission: the plugin's settings capability (as XTFW\Rest\Controller::permission()).
	 *
	 * @return bool|\WP_Error
	 */
	public function permission() {

		if ( current_user_can( $this->services->plugin()->capability() ) ) {
			return true;
		}

		return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to manage these settings.', 'xt-framework' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * POST /checklist/dismiss.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function dismiss( $request ) {

		$undo = $request->get_param( 'undo' );
		$undo = is_string( $undo ) ? ! in_array( strtolower( $undo ), array( '', '0', 'false' ), true ) : (bool) $undo;

		$this->set_dismissed( ! $undo );

		return rest_ensure_response( array( 'dismissed' => ! $undo ) );
	}

	/**
	 * Slugs the user dismissed.
	 *
	 * @param int $user_id User (0: current).
	 * @return string[]
	 */
	protected function dismissed_slugs( $user_id ) {

		if ( ! $user_id || ! function_exists( 'get_user_meta' ) ) {
			return array();
		}

		$slugs = get_user_meta( $user_id, self::META, true );

		return is_array( $slugs ) ? array_values( array_filter( $slugs, 'is_string' ) ) : array();
	}

	/**
	 * User id (0: current).
	 *
	 * @param int $user_id User.
	 * @return int
	 */
	protected function user( $user_id ) {
		return $user_id ? (int) $user_id : ( function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0 );
	}

	/**
	 * Did the user dismiss this plugin's checklist.
	 *
	 * @param int $user_id User (0: current).
	 * @return bool
	 */
	public function is_dismissed( $user_id = 0 ) {
		return in_array( $this->services->plugin()->slug(), $this->dismissed_slugs( $this->user( $user_id ) ), true );
	}

	/**
	 * Dismiss (or restore) this plugin's checklist for a user.
	 *
	 * @param bool $dismissed Dismissed.
	 * @param int  $user_id   User (0: current).
	 * @return void
	 */
	public function set_dismissed( $dismissed, $user_id = 0 ) {

		$user_id = $this->user( $user_id );

		if ( ! $user_id ) {
			return;
		}

		$slug  = $this->services->plugin()->slug();
		$slugs = array_values( array_diff( $this->dismissed_slugs( $user_id ), array( $slug ) ) );

		if ( $dismissed ) {
			$slugs[] = $slug;
		}

		if ( $slugs ) {
			update_user_meta( $user_id, self::META, $slugs );
		} else {
			delete_user_meta( $user_id, self::META );
		}
	}

	/**
	 * Done state of normalized items (Schema::checklist()).
	 *
	 * @param array[] $items  Items by id, each with `done_if` `{ condition }` or `{ callback }`.
	 * @param array   $values Stored values by field id.
	 * @param mixed   $arg    Argument passed to callbacks (the plugin's Services).
	 * @return array<string,bool>
	 */
	public static function resolve( array $items, array $values, $arg = null ) {

		$done = array();

		foreach ( $items as $item ) {

			$id     = (string) $item['id'];
			$rule   = isset( $item['done_if'] ) && is_array( $item['done_if'] ) ? $item['done_if'] : array();
			$result = false;

			if ( isset( $rule['condition'] ) ) {
				$result = Conditions::evaluate( $rule['condition'], $values );
			} elseif ( isset( $rule['callback'] ) && is_callable( $rule['callback'] ) ) {
				try {
					$result = (bool) call_user_func( $rule['callback'], $arg );
				} catch ( \Throwable $e ) {
					$result = false;
				}
			}

			$done[ $id ] = $result;
		}

		return $done;
	}

	/**
	 * State for the schema JSON: `{ done: { id: bool }, dismissed: bool }`.
	 *
	 * @param array[]|null $items Items (default: the schema's).
	 * @return array{done:array<string,bool>,dismissed:bool}
	 */
	public function state( $items = null ) {

		$items = is_array( $items ) ? $items : $this->services->schema()->checklist();

		return array(
			// Secret fields count as their "is set" flag (their value never reaches a condition).
			'done'      => $items ? self::resolve( $items, array_merge( $this->services->store()->values(), $this->services->store()->secret_flags() ), $this->services ) : array(),
			'dismissed' => $this->is_dismissed(),
		);
	}

	/**
	 * Summary for the XT dashboard row: `{ done, total, dismissed }`, null without items.
	 *
	 * @return array{done:int,total:int,dismissed:bool}|null
	 */
	public function summary() {

		$items = $this->services->schema()->checklist();

		if ( ! $items ) {
			return null;
		}

		$state = $this->state( $items );

		return array(
			'done'      => count( array_filter( $state['done'] ) ),
			'total'     => count( $items ),
			'dismissed' => $state['dismissed'],
		);
	}
}
