<?php
/**
 * REST routes of a Framework 3 plugin.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Rest;

use XTFW\Core\Services;
use XTFW\Settings\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Routes under `xtfw/v1/{plugin}` (docs/framework-3-api.md section 4). Every route needs the
 * plugin's settings capability; cookie requests need the `wp_rest` nonce (checked by WordPress).
 */
class Controller {

	const NAMESPACE_V1 = 'xtfw/v1';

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
	 * Route base: `/{slug}`.
	 *
	 * @return string
	 */
	protected function base() {
		return '/' . $this->services->plugin()->slug();
	}

	/**
	 * Absolute REST base URL of the plugin.
	 *
	 * @param Services $services Services.
	 * @return string
	 */
	public static function rest_base( Services $services ) {
		return rest_url( self::NAMESPACE_V1 . '/' . $services->plugin()->slug() );
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes() {

		$base       = $this->base();
		$permission = array( $this, 'permission' );

		$routes = array(
			'/schema'                                => array(
				array( 'GET', 'get_schema' ),
			),
			'/settings'                              => array(
				array( 'GET', 'get_settings' ),
				array(
					'POST',
					'save_settings',
					array(
						'values' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			),
			'/settings/reset'                        => array(
				array( 'POST', 'reset_settings' ),
			),
			'/settings/export'                       => array(
				array( 'GET', 'export_settings' ),
			),
			'/settings/import'                       => array(
				array(
					'POST',
					'import_settings',
					array(
						'data'        => array(
							'type'     => 'object',
							'required' => true,
						),
						'dry_run'     => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'keep_locked' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			),
			'/history'                               => array(
				array( 'GET', 'get_history' ),
			),
			'/history/(?P<id>[A-Za-z0-9-]+)/restore' => array(
				array(
					'POST',
					'restore_history',
					array(
						'dry_run' => array(
							'type'    => 'boolean',
							'default' => true,
						),
					),
				),
			),
			'/modules'                               => array(
				array( 'GET', 'get_modules' ),
				array(
					'POST',
					'save_modules',
					array(
						'modules' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			),
			'/preview'                               => array(
				array( 'POST', 'create_preview' ),
			),
			'/wizard'                                => array(
				array( 'GET', 'get_wizard' ),
				array( 'POST', 'save_wizard' ),
			),
			'/status'                                => array(
				array( 'GET', 'get_status' ),
			),
			'/reports/(?P<id>[A-Za-z0-9_-]+)'        => array(
				array( 'GET', 'get_report' ),
			),
			'/reports/(?P<id>[A-Za-z0-9_-]+)/export' => array(
				array( 'GET', 'export_report' ),
			),
			'/emails/(?P<id>[a-z0-9_]+)/preview'     => array(
				array( 'GET', 'preview_email' ),
			),
			'/emails/(?P<id>[a-z0-9_]+)/test'        => array(
				array( 'POST', 'test_email' ),
			),
		);

		foreach ( $routes as $route => $endpoints ) {

			$args = array();

			foreach ( $endpoints as $endpoint ) {
				$args[] = array(
					'methods'             => $endpoint[0],
					'callback'            => array( $this, $endpoint[1] ),
					'permission_callback' => $permission,
					'args'                => isset( $endpoint[2] ) ? $endpoint[2] : array(),
				);
			}

			register_rest_route( self::NAMESPACE_V1, $base . $route, $args );
		}
	}

	/**
	 * Permission: the plugin's settings capability.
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
	 * Store.
	 *
	 * @return Store
	 */
	protected function store() {
		return $this->services->store();
	}

	/**
	 * Body parameter as an array.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $key     Key.
	 * @return array
	 */
	protected function param_array( $request, $key ) {
		$value = $request->get_param( $key );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Settings payload. Secret fields carry a placeholder instead of their value:
	 * `values.<id> = { set, last4?, source? }`, `defaults.<id> = { set: false }`.
	 *
	 * @return array{values:object,defaults:object,changed:array}
	 */
	protected function settings_payload() {

		$store = $this->store();
		$store->flush();

		$values   = $store->values();
		$defaults = $store->defaults();

		foreach ( $store->secret_states() as $id => $state ) {
			$values[ $id ]   = (object) $state;
			$defaults[ $id ] = (object) array( 'set' => false );
		}

		return array(
			'values'   => (object) $values,
			'defaults' => (object) $defaults,
			'changed'  => $store->changed(),
			'held'     => (object) $store->held(),
		);
	}

	/**
	 * GET /schema.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_schema() {

		$services = $this->services;
		$gate     = $services->gate();
		$resolver = $services->resolver();

		$schema = $services->schema()->to_rest(
			array(
				'is_pro'      => $gate->is_pro(),
				'modules'     => $services->modules()->states(),
				'can_edit'    => current_user_can( $services->plugin()->capability() ),
				'rest_base'   => self::rest_base( $services ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'upgrade_url' => $gate->upgrade_url( 'settings' ),
				'trial_url'   => $gate->trial_url(),
				'resolve_url' => array( $resolver, 'resolve' ),
			)
		);

		return rest_ensure_response( $schema );
	}

	/**
	 * GET /settings.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings() {
		return rest_ensure_response( $this->settings_payload() );
	}

	/**
	 * POST /settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_settings( $request ) {

		$result = $this->store()->save( $this->param_array( $request, 'values' ), 'save' );

		if ( $this->store()->failed() ) {
			return $this->store()->failed();
		}

		if ( $result['errors'] ) {
			$error = Store::invalid_error( $result['errors'] );
			$error->add_data(
				array(
					'status'  => 400,
					'fields'  => $result['errors'],
					'ignored' => $result['ignored'],
				)
			);
			return $error;
		}

		return rest_ensure_response(
			array_merge(
				$this->settings_payload(),
				array(
					'saved'   => $result['saved'],
					'ignored' => $result['ignored'],
				)
			)
		);
	}

	/**
	 * POST /settings/reset: `{ scope: 'all' }`, `{ section: id }` or `{ fields: [ids] }`.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reset_settings( $request ) {

		$schema = $this->services->schema();
		$ids    = array();

		if ( 'all' === $request->get_param( 'scope' ) ) {
			$ids = array_keys( $schema->writable_fields() );
		} elseif ( null !== $request->get_param( 'section' ) ) {
			// Compared as is against the declared ids (no case folding).
			$section = $request->get_param( 'section' );
			if ( ! is_string( $section ) || ! $schema->section( $section ) ) {
				return new \WP_Error( 'xtfw_unknown_section', __( 'Unknown section.', 'xt-framework' ), array( 'status' => 400 ) );
			}
			$ids = $schema->section_field_ids( $section );
		} elseif ( is_array( $request->get_param( 'fields' ) ) ) {
			$ids = array_values( array_filter( $request->get_param( 'fields' ), 'is_string' ) );
			$ids = array_values( array_filter( $ids, array( $schema, 'has_field' ) ) );
		} else {
			return new \WP_Error( 'xtfw_reset_scope', __( 'Say what to reset: scope, section or fields.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		$reset = $this->store()->reset( $ids, 'reset' );

		if ( $this->store()->failed() ) {
			return $this->store()->failed();
		}

		return rest_ensure_response( array_merge( $this->settings_payload(), array( 'reset' => $reset ) ) );
	}

	/**
	 * GET /settings/export.
	 *
	 * @return \WP_REST_Response
	 */
	public function export_settings() {
		return rest_ensure_response( $this->services->transfer()->export() );
	}

	/**
	 * POST /settings/import.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function import_settings( $request ) {

		$result = $this->services->transfer()->import(
			$this->param_array( $request, 'data' ),
			(bool) $request->get_param( 'dry_run' ),
			array( 'keep_locked' => (bool) $request->get_param( 'keep_locked' ) )
		);

		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * GET /history.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_history() {

		$history = $this->store()->history();

		return rest_ensure_response( array( 'items' => $history ? $history->items() : array() ) );
	}

	/**
	 * POST /history/{id}/restore.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function restore_history( $request ) {

		$result = $this->services->transfer()->restore( (string) $request->get_param( 'id' ), (bool) $request->get_param( 'dry_run' ) );

		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * GET /modules.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_modules() {
		return rest_ensure_response( array( 'modules' => (object) $this->services->modules()->states() ) );
	}

	/**
	 * POST /modules.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_modules( $request ) {

		$result = $this->services->modules()->set( $this->param_array( $request, 'modules' ) );

		if ( isset( $result['error'] ) ) {
			return $result['error'];
		}

		return rest_ensure_response(
			array(
				'modules' => (object) $result['states'],
				'ignored' => $result['ignored'],
			)
		);
	}

	/**
	 * POST /preview.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function create_preview( $request ) {

		$ref    = $request->get_param( 'url' );
		$result = $this->services->preview()->create_draft( $this->param_array( $request, 'values' ), is_string( $ref ) ? $ref : null );

		return rest_ensure_response( $result );
	}

	/**
	 * GET /wizard.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_wizard() {
		return rest_ensure_response( $this->services->wizard_state() );
	}

	/**
	 * POST /wizard: `{ step?, values?, status?: done|dismissed }`.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_wizard( $request ) {

		$values = $this->param_array( $request, 'values' );

		if ( $values ) {
			$result = $this->store()->save( $values, 'wizard' );
			if ( $this->store()->failed() ) {
				return $this->store()->failed();
			}
			if ( $result['errors'] ) {
				return Store::invalid_error( $result['errors'] );
			}
		}

		$state = $this->services->wizard_state();
		$step  = $request->get_param( 'step' );

		if ( is_string( $step ) && '' !== $step ) {
			$state['step'] = sanitize_key( $step );
			if ( 'new' === $state['status'] || 'pending' === $state['status'] ) {
				$state['status'] = 'started';
			}
		}

		$status = $request->get_param( 'status' );

		if ( in_array( $status, array( 'done', 'dismissed' ), true ) ) {
			$state['status'] = $status;
		}

		$this->services->update_meta( array( 'wizard' => $state ) );

		return rest_ensure_response( $state );
	}

	/**
	 * GET /reports/{id}?from=YYYY-MM-DD&to=YYYY-MM-DD.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_report( $request ) {

		$data = $this->services->reports()->run( (string) $request->get_param( 'id' ), $request->get_param( 'from' ), $request->get_param( 'to' ) );

		return is_wp_error( $data ) ? $data : rest_ensure_response( $data );
	}

	/**
	 * GET /reports/{id}/export: the report as a CSV download.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function export_report( $request ) {

		$reports = $this->services->reports();
		$data    = $reports->run( (string) $request->get_param( 'id' ), $request->get_param( 'from' ), $request->get_param( 'to' ) );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$csv      = \XTFW\Events\Reports::to_csv( $data );
		$response = new \WP_REST_Response( $csv, 200 );
		$response->header( 'Content-Type', 'text/csv; charset=utf-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="' . $reports->filename( $data ) . '"' );

		// The REST server would JSON-encode the string: print it as is instead.
		add_filter(
			'rest_pre_serve_request',
			function ( $served, $result ) use ( $response, $csv ) {
				if ( $result === $response || ( $result instanceof \WP_REST_Response && $result->get_data() === $csv ) ) {
					echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download.
					return true;
				}
				return $served;
			},
			10,
			2
		);

		return $response;
	}

	/**
	 * GET /emails/{id}/preview → `{ subject, heading, html }`.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function preview_email( $request ) {

		$data = $this->services->emails()->preview( (string) $request->get_param( 'id' ) );

		return is_wp_error( $data ) ? $data : rest_ensure_response( $data );
	}

	/**
	 * POST /emails/{id}/test → `{ sent, to }` (to the current user).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function test_email( $request ) {

		$data = $this->services->emails()->send_test( (string) $request->get_param( 'id' ) );

		return is_wp_error( $data ) ? $data : rest_ensure_response( $data );
	}

	/**
	 * GET /status.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_status() {
		return rest_ensure_response( array( 'checks' => $this->services->status()->checks() ) );
	}
}
