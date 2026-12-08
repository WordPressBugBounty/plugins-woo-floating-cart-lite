<?php
/**
 * Per-product (and per-term) panel on the edit screens, drawn with the admin app's controls.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Admin;

use XTFW\Core\Services;
use XTFW\Rest\Controller;
use XTFW\Settings\Schema;
use XTFW\Settings\Validator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The schema's `product_panel`: per-object fields stored in meta `_{prefix}_{field id}` (post meta
 * for `post_types`, term meta for `taxonomies`), insight rows and one-click actions.
 *
 *     'product_panel' => array(
 *         'title'      => 'Wishlist',
 *         'fields'     => array( array( 'id' => 'hide_heart', 'type' => 'toggle', 'label' => 'Hide the heart' ) ),
 *         'insights'   => 'my_insights',           // fn( $object_id, $services, $type ) → [ { label, value } ]
 *         'actions'    => array( array( 'id' => 'notify', 'label' => 'Notify them now', 'tier' => 'pro',
 *                                       'callback' => 'my_notify', 'confirm' => 'Send now?' ) ),
 *         'post_types' => array( 'product' ),
 *         'taxonomies' => array( 'product_cat', 'product_tag' ),   // term edit and add screens (3.0.0.36)
 *     ),
 *
 * Screens (3.0.0.36): the panel is drawn by the admin app (lazy chunk `panel`) with the same rows
 * and controls as the settings screen, from a JSON payload printed in a mount point; the values
 * travel in one hidden JSON input that saves with the product or term form. Classic product editor:
 * a product data tab. Block product editor and other `post_types`: a side meta box. Terms: a row on
 * the edit form and a block on the add form. Fields go through the same JSON Schema checks and
 * sanitizers as settings, with tier and module rules (Pro fields without the licence and fields of a
 * module that is off are never saved). Actions run in place over REST
 * (`POST /xtfw/v1/{slug}/panel/action`), never by reloading the page.
 */
class Product_Panel {

	/**
	 * Services.
	 *
	 * @var Services
	 */
	protected $services;

	/**
	 * Schema of the panel's fields.
	 *
	 * @var Schema|null
	 */
	protected $fields;

	/**
	 * Constructor.
	 *
	 * @param Services $services Services.
	 */
	public function __construct( Services $services ) {
		$this->services = $services;
	}

	/**
	 * Admin hooks (cheap; the schema is read only on the screens and saves that need it).
	 *
	 * @return void
	 */
	public function hooks() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'tab_panel' ) );
		add_action( 'add_meta_boxes', array( $this, 'meta_boxes' ), 10, 2 );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save' ), 20, 1 );
		add_action( 'save_post', array( $this, 'save_other' ), 20, 2 );
		add_action( 'admin_init', array( $this, 'term_hooks' ) );
		add_action( 'created_term', array( $this, 'save_term' ), 20, 3 );
		add_action( 'edited_term', array( $this, 'save_term' ), 20, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 1001 );
		// Variation rows (3.0.0.36): fields with `objects` 'variation', saved by WooCommerce's Ajax save.
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'variation_panel' ), 20, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation' ), 20, 2 );
	}

	// ----- Scope. -----

	/**
	 * Where each field shows: id => objects ('post', 'variation', 'term', or a taxonomy slug).
	 *
	 * @return array<string,string[]>
	 */
	public function scopes() {

		$out = array();

		foreach ( $this->panel() ? $this->panel()['fields'] : array() as $field ) {
			$out[ $field['id'] ] = isset( $field['objects'] ) ? (array) $field['objects'] : array( 'post', 'term' );
		}

		return $out;
	}

	/**
	 * Does a field show on an object kind.
	 *
	 * @param string $id   Field id.
	 * @param string $kind 'post', 'variation' or 'term:{taxonomy}' ('term' alone: any taxonomy).
	 * @return bool
	 */
	public function in_scope( $id, $kind ) {

		$scopes  = $this->scopes();
		$objects = isset( $scopes[ $id ] ) ? $scopes[ $id ] : array( 'post', 'term' );

		if ( 0 === strpos( (string) $kind, 'term' ) ) {
			$taxonomy = (string) substr( (string) $kind, 5 );
			return in_array( 'term', $objects, true ) || ( '' !== $taxonomy && in_array( $taxonomy, $objects, true ) );
		}

		return in_array( (string) $kind, $objects, true );
	}

	/**
	 * Field ids for an object kind.
	 *
	 * @param string $kind Kind (see in_scope()).
	 * @return string[]
	 */
	public function ids_for( $kind ) {
		return array_values( array_filter( array_keys( $this->scopes() ), fn( $id ) => $this->in_scope( $id, $kind ) ) );
	}

	/**
	 * Declaration (normalized by Schema).
	 *
	 * @return array
	 */
	public function panel() {
		return $this->services->schema()->product_panel();
	}

	/**
	 * Is a panel declared.
	 *
	 * @return bool
	 */
	public function declared() {
		return (bool) $this->panel();
	}

	/**
	 * Plugin prefix.
	 *
	 * @return string
	 */
	protected function prefix() {
		return $this->services->plugin()->prefix();
	}

	/**
	 * Meta key of a field: `_{prefix}_{id}`.
	 *
	 * @param string $id Field id.
	 * @return string
	 */
	public function meta_key( $id ) {
		return '_' . $this->prefix() . '_' . $id;
	}

	/**
	 * Schema of the panel's fields (each in the section `product_panel`), for the validator, the
	 * sanitizers and the app.
	 *
	 * @return Schema
	 */
	public function field_schema() {

		if ( null === $this->fields ) {

			$fields = array();

			foreach ( $this->panel() ? $this->panel()['fields'] : array() as $field ) {
				$fields[] = array_merge( array( 'label' => $field['id'] ), $field, array( 'section' => 'product_panel' ) );
			}

			$this->fields = new Schema(
				array(
					'storage'  => array( 'type' => 'native' ),
					'sections' => array(
						array(
							'id'    => 'product_panel',
							'title' => $this->panel() ? $this->panel()['title'] : '',
						),
					),
					'fields'   => $fields,
				),
				$this->services->plugin(),
				Services::types()
			);
		}

		return $this->fields;
	}

	/**
	 * Module states of the plugin (null when it has no modules).
	 *
	 * @return array|null
	 */
	protected function modules() {
		return $this->services->schema()->modules() ? $this->services->modules()->states() : null;
	}

	/**
	 * Why a field or action cannot be used: locked|module|'' .
	 *
	 * @param array $item Field or action (tier, module).
	 * @return string
	 */
	public function lock_reason( array $item ) {

		if ( isset( $item['tier'] ) && 'pro' === $item['tier'] && ! $this->services->gate()->is_pro() ) {
			return 'locked';
		}

		$modules = $this->modules();

		if ( null !== $modules && ! empty( $item['module'] ) && empty( $modules[ $item['module'] ] ) ) {
			return 'module';
		}

		return '';
	}

	// ----- Values. -----

	/**
	 * Stored value of a field, decoded, or its default.
	 *
	 * @param int    $object_id Post or term id.
	 * @param string $id        Field id.
	 * @param string $type      'post' or 'term'.
	 * @return mixed
	 */
	public function get( $object_id, $id, $type = 'post' ) {

		$field = $this->field_schema()->field( (string) $id );

		if ( ! $field ) {
			return null;
		}

		$type  = 'term' === $type ? 'term' : 'post';
		$panel = $this->panel();

		if ( $panel && $panel['load'] ) {
			$all = $this->values( $object_id, $type );
			return $all[ $id ];
		}

		$key = $this->meta_key( $id );

		if ( ! metadata_exists( $type, (int) $object_id, $key ) ) {
			return $this->field_schema()->default_value( $id );
		}

		return self::decode( $field, get_metadata( $type, (int) $object_id, $key, true ) );
	}

	/**
	 * Every field's value for an object.
	 *
	 * @param int    $object_id Post or term id.
	 * @param string $type      'post' or 'term'.
	 * @return array id => value.
	 */
	public function values( $object_id, $type = 'post' ) {

		$out   = array();
		$panel = $this->panel();

		// A panel with its own storage (`load`): its values over the defaults.
		if ( $panel && $panel['load'] ) {
			$loaded = call_user_func( $panel['load'], (int) $object_id, 'term' === $type ? 'term' : 'post', $this->services );
			$loaded = is_array( $loaded ) ? $loaded : array();
			foreach ( $this->field_schema()->fields() as $id => $field ) {
				$out[ $id ] = array_key_exists( $id, $loaded ) ? self::decode( $field, $loaded[ $id ] ) : $this->field_schema()->default_value( $id );
			}
			return $out;
		}

		foreach ( array_keys( $this->field_schema()->fields() ) as $id ) {
			$out[ $id ] = $this->get( $object_id, $id, $type );
		}

		return $out;
	}

	/**
	 * A meta value as the field's type (toggles are stored as yes/no, like WooCommerce's own).
	 *
	 * @param array $field Field.
	 * @param mixed $value Meta value.
	 * @return mixed
	 */
	public static function decode( array $field, $value ) {

		if ( 'toggle' === $field['type'] ) {
			return 'yes' === $value || true === $value || '1' === $value;
		}

		if ( in_array( $field['type'], array( 'number', 'range', 'split' ), true ) && is_numeric( $value ) ) {
			return false !== strpos( (string) $value, '.' ) ? (float) $value : (int) $value;
		}

		return $value;
	}

	/**
	 * A sanitized value for meta.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function encode( array $field, $value ) {
		return 'toggle' === $field['type'] ? ( $value ? 'yes' : 'no' ) : $value;
	}

	/**
	 * Posted values (the panel's JSON, decoded) for the validator: only fields that can be written.
	 *
	 * @param array  $input Values by field id, as the app holds them.
	 * @param string $kind  Object kind: only its fields are taken ('' = every field).
	 * @return array id => value.
	 */
	public function from_form( array $input, $kind = '' ) {

		$out = array();

		foreach ( $this->field_schema()->fields() as $id => $field ) {

			if ( ! $field['writable'] || '' !== $this->lock_reason( $field ) || ! array_key_exists( $id, $input ) || ( '' !== $kind && ! $this->in_scope( $id, $kind ) ) ) {
				continue;
			}

			$value = $input[ $id ];

			if ( 'toggle' === $field['type'] ) {
				$value = true === $value || 1 === $value || '1' === $value || 'yes' === $value;
			} elseif ( in_array( $field['type'], array( 'number', 'range', 'split' ), true ) ) {
				$value = is_numeric( $value ) ? $value + 0 : $value;
			} elseif ( in_array( $field['type'], array( 'product', 'term' ), true ) ) {
				$value = ! empty( $field['multiple'] ) ? array_values( array_filter( array_map( 'absint', (array) $value ) ) ) : absint( is_array( $value ) ? reset( $value ) : $value );
			}

			$out[ $id ] = $value;
		}

		return $out;
	}

	/**
	 * Validate and store posted values.
	 *
	 * @param int    $object_id Post or term id.
	 * @param array  $input     Values by field id.
	 * @param string $type      'post' or 'term'.
	 * @param string $kind      Object kind (see in_scope()); '' takes every field.
	 * @return array{saved:array,errors:array,ignored:array}
	 */
	public function store( $object_id, array $input, $type = 'post', $kind = '' ) {

		$type      = 'term' === $type ? 'term' : 'post';
		$validator = new Validator( $this->field_schema(), $this->services->gate()->is_pro(), $this->modules(), 'native' );
		$result    = $validator->validate( $this->from_form( $input, $kind ), $this->values( $object_id, $type ) );
		$saved     = array();

		$panel = $this->panel();

		if ( $panel && $panel['save'] ) {
			// Own storage: every value (the changed ones over the current), in one call.
			if ( $result['values'] ) {
				call_user_func( $panel['save'], (int) $object_id, array_merge( $this->values( $object_id, $type ), $result['values'] ), $type, $this->services );
				$saved = array_keys( $result['values'] );
			}
		} else {
			foreach ( $result['values'] as $id => $value ) {
				update_metadata( $type, (int) $object_id, $this->meta_key( $id ), self::encode( $this->field_schema()->field( $id ), $value ) );
				$saved[] = $id;
			}
		}

		if ( 'term' === $type ) {
			/**
			 * Term panel values saved.
			 *
			 * @param string $plugin  Plugin slug.
			 * @param int    $term_id Term id.
			 * @param array  $values  Saved values by field id.
			 * @param array  $errors  Rejected values: id => message.
			 */
			do_action( 'xtfw_term_panel_saved', $this->services->plugin()->slug(), (int) $object_id, $result['values'], $result['errors'] );
		} else {
			/**
			 * Product (post) panel values saved.
			 *
			 * @param string $plugin  Plugin slug.
			 * @param int    $post_id Post id.
			 * @param array  $values  Saved values by field id.
			 * @param array  $errors  Rejected values: id => message.
			 */
			do_action( 'xtfw_product_panel_saved', $this->services->plugin()->slug(), (int) $object_id, $result['values'], $result['errors'] );
		}

		return array(
			'saved'   => $saved,
			'errors'  => $result['errors'],
			'ignored' => $result['ignored'],
		);
	}

	// ----- Screens. -----

	/**
	 * Is the block product editor on.
	 *
	 * @return bool
	 */
	public static function block_product_editor() {
		return class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' )
			&& \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'product_block_editor' );
	}

	/**
	 * Tab id.
	 *
	 * @return string
	 */
	protected function tab_id() {
		return 'xtfw_' . $this->prefix();
	}

	/**
	 * Product data tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function tab( $tabs ) {

		if ( ! $this->declared() || ! in_array( 'product', $this->panel()['post_types'], true ) || ! $this->shows_on( 'post' ) ) {
			return $tabs;
		}

		$tabs = is_array( $tabs ) ? $tabs : array();

		$tabs[ $this->tab_id() ] = array(
			'label'    => $this->panel()['title'],
			'target'   => $this->tab_id() . '_panel',
			'class'    => array( 'xtfw-product-tab' ),
			'priority' => 85,
		);

		return $tabs;
	}

	/**
	 * Product data panel.
	 *
	 * @return void
	 */
	public function tab_panel() {

		global $post;

		if ( ! $this->declared() || ! is_object( $post ) || ! in_array( 'product', $this->panel()['post_types'], true ) || ! $this->shows_on( 'post' ) ) {
			return;
		}

		echo '<div id="' . esc_attr( $this->tab_id() . '_panel' ) . '" class="panel woocommerce_options_panel hidden xtfw-pp">';
		echo $this->mount( (int) $post->ID, 'post', 'tab' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in mount().
		echo '</div>';
	}

	/**
	 * Side meta box (block product editor, other post types).
	 *
	 * @param string $post_type Post type.
	 * @param mixed  $post      Post.
	 * @return void
	 */
	public function meta_boxes( $post_type, $post = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Hook signature.

		if ( ! $this->declared() || ! in_array( $post_type, $this->panel()['post_types'], true ) || ! $this->shows_on( 'post' ) ) {
			return;
		}

		if ( 'product' === $post_type && ! self::block_product_editor() ) {
			return;
		}

		add_meta_box(
			$this->tab_id() . '_box',
			$this->panel()['title'],
			function ( $post ) {
				echo '<div class="xtfw-pp xtfw-pp-box">' . $this->mount( (int) $post->ID, 'post', 'box' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in mount().
			},
			$post_type,
			'side'
		);
	}

	/**
	 * Term screens: the panel's taxonomies get a block on their add and edit forms.
	 *
	 * @return void
	 */
	public function term_hooks() {

		global $pagenow;

		if ( ! in_array( $pagenow, array( 'edit-tags.php', 'term.php' ), true ) || ! $this->declared() ) {
			return;
		}

		foreach ( $this->panel()['taxonomies'] as $taxonomy ) {
			if ( ! $this->ids_for( 'term:' . $taxonomy ) ) {
				continue;
			}
			add_action(
				$taxonomy . '_add_form_fields',
				function () use ( $taxonomy ) {
					echo '<div class="form-field xtfw-pp xtfw-pp-term">' . $this->mount( 0, 'term', 'term-add', array( 'taxonomy' => $taxonomy ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in mount().
				}
			);
			add_action(
				$taxonomy . '_edit_form_fields',
				function ( $term ) use ( $taxonomy ) {
					echo '<tr class="form-field xtfw-pp xtfw-pp-term"><th scope="row">' . esc_html( $this->panel()['title'] ) . '</th><td>' . $this->mount( (int) $term->term_id, 'term', 'term-edit', array( 'taxonomy' => $taxonomy ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in mount().
				}
			);
		}
	}

	/**
	 * Is the current admin screen one where the panel shows.
	 *
	 * @param string $hook_suffix Admin page hook.
	 * @return bool
	 */
	protected function on_panel_screen( $hook_suffix ) {

		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php', 'edit-tags.php', 'term.php' ), true ) || ! $this->declared() ) {
			return false;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen ) {
			return false;
		}

		$panel = $this->panel();

		return '' !== (string) $screen->taxonomy
			? in_array( $screen->taxonomy, $panel['taxonomies'], true )
			: in_array( $screen->post_type, $panel['post_types'], true );
	}

	/**
	 * Load the admin app bundle (it mounts the panel) and the plugin's admin extension.
	 *
	 * @param string $hook_suffix Admin page hook.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {

		if ( ! $this->on_panel_screen( $hook_suffix ) ) {
			return;
		}

		if ( ! wp_script_is( App::HANDLE, 'enqueued' ) ) {
			App::enqueue_bundle(
				array(
					'mode'     => 'panel',
					'plugin'   => '',
					'restBase' => untrailingslashit( rest_url( 'xtfw/v1' ) ),
					'nonce'    => wp_create_nonce( 'wp_rest' ),
				)
			);
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Documented in App::enqueue().
		do_action( 'xtfw_admin_enqueue_' . $this->services->plugin()->slug(), $this->services );
	}

	/**
	 * What the app needs to draw the panel for one object.
	 *
	 * @param int    $object_id Post or term id (0 on the add-term form).
	 * @param string $type      'post' or 'term'.
	 * @param string $context   tab|box|term-add|term-edit|variation.
	 * @param array  $extra     `taxonomy` (term forms), `loop` (variation row index).
	 * @return array
	 */
	public function data( $object_id, $type = 'post', $context = 'tab', array $extra = array() ) {

		$kind = self::kind( $type, $context, $object_id, isset( $extra['taxonomy'] ) ? (string) $extra['taxonomy'] : '' );

		$gate   = $this->services->gate();
		$schema = $this->field_schema()->to_rest(
			array(
				'is_pro'      => $gate->is_pro(),
				'modules'     => null !== $this->modules() ? $this->modules() : array(),
				'can_edit'    => true,
				'rest_base'   => Controller::rest_base( $this->services ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'upgrade_url' => $gate->upgrade_url( 'product_panel' ),
				'trial_url'   => $gate->trial_url(),
				'resolve_url' => null,
			)
		);
		// Product pickers never offer the product being edited.
		if ( 'post' === $type && $object_id ) {
			foreach ( $schema['fields'] as $i => $field ) {
				if ( 'product' === $field['type'] ) {
					// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- A picker option for the admin app, not a query argument.
					$schema['fields'][ $i ]['exclude'] = array( (int) $object_id );
				}
			}
		}

		$visible = array();
		foreach ( $this->field_schema()->fields() as $id => $field ) {
			if ( 'module' !== $this->lock_reason( $field ) && $this->in_scope( $id, $kind ) ) {
				$visible[] = $id;
			}
		}

		$actions = array();
		foreach ( $this->panel()['actions'] as $action ) {
			$reason = $this->lock_reason( $action );
			if ( 'module' === $reason ) {
				continue;
			}
			$actions[] = array(
				'id'          => $action['id'],
				'label'       => $action['label'],
				'description' => $action['description'],
				'confirm'     => $action['confirm'],
				'tier'        => $action['tier'],
				'locked'      => 'locked' === $reason,
			);
		}

		return array(
			'plugin'   => $this->services->plugin()->slug(),
			'prefix'   => $this->prefix(),
			'title'    => $this->panel()['title'],
			'object'   => array(
				'type' => 'term' === $type ? 'term' : 'post',
				'id'   => (int) $object_id,
			),
			'context'  => $context,
			'schema'   => $schema,
			'visible'  => $visible,
			'values'   => $object_id ? $this->values( $object_id, $type ) : $this->field_schema()->defaults(),
			'insights' => $object_id && 'variation' !== $kind ? $this->insights( $object_id, $type ) : array(),
			'actions'  => $object_id && 'variation' !== $kind ? $actions : array(),
			'restPath' => '/xtfw/v1/' . $this->services->plugin()->slug(),
			'input'    => 'variation' === $kind ? 'xtfw_pp_var[' . $this->prefix() . '][' . ( isset( $extra['loop'] ) ? (int) $extra['loop'] : 0 ) . ']' : 'xtfw_pp_json[' . $this->prefix() . ']',
		);
	}

	/**
	 * Object kind of a screen: 'post', 'variation' or 'term:{taxonomy}'.
	 *
	 * @param string $type      'post' or 'term'.
	 * @param string $context   Context.
	 * @param int    $object_id Object id.
	 * @param string $taxonomy  Taxonomy (term forms).
	 * @return string
	 */
	public static function kind( $type, $context, $object_id = 0, $taxonomy = '' ) {

		if ( 'variation' === $context ) {
			return 'variation';
		}

		if ( 'term' !== $type ) {
			return 'post';
		}

		if ( '' === $taxonomy && $object_id ) {
			$term     = get_term( (int) $object_id );
			$taxonomy = $term && ! is_wp_error( $term ) ? $term->taxonomy : '';
		}

		return 'term:' . $taxonomy;
	}

	/**
	 * Does the panel have anything for a kind (fields, or actions on posts).
	 *
	 * @param string $kind Kind.
	 * @return bool
	 */
	public function shows_on( $kind ) {
		return (bool) $this->ids_for( $kind ) || ( 'post' === $kind && ! empty( $this->panel()['actions'] ) );
	}

	/**
	 * The mount point: the payload, the hidden JSON input the app keeps current, and the nonce.
	 *
	 * @param int    $object_id Post or term id.
	 * @param string $type      'post' or 'term'.
	 * @param string $context   tab|box|term-add|term-edit|variation.
	 * @param array  $extra     See data().
	 * @return string
	 */
	public function mount( $object_id, $type = 'post', $context = 'tab', array $extra = array() ) {

		$data = $this->data( $object_id, $type, $context, $extra );

		if ( 'variation' === $context ) {
			// One row of many: the nonce carries no id, the row's inputs post with WooCommerce's Ajax save.
			return '<div class="xtfw xtfw-panel is-variation" data-xtfw-panel="' . esc_attr( (string) wp_json_encode( $data ) ) . '"></div>'
				. '<input type="hidden" name="' . esc_attr( $data['input'] ) . '" value="' . esc_attr( (string) wp_json_encode( (object) $data['values'] ) ) . '" />'
				. '<input type="hidden" name="_xtfw_pp_var_' . esc_attr( $this->prefix() ) . '" value="' . esc_attr( wp_create_nonce( 'xtfw_product_panel_var_' . $this->prefix() ) ) . '" />';
		}

		return '<div class="xtfw xtfw-panel is-' . esc_attr( $context ) . '" data-xtfw-panel="' . esc_attr( (string) wp_json_encode( $data ) ) . '">'
			. '<p class="xtfw-panel-loading">' . esc_html__( 'Loading…', 'xt-framework' ) . '</p></div>'
			. '<input type="hidden" name="' . esc_attr( $data['input'] ) . '" value="' . esc_attr( (string) wp_json_encode( (object) $data['values'] ) ) . '" />'
			. wp_nonce_field( 'xtfw_product_panel_' . $this->prefix(), '_xtfw_pp_' . $this->prefix(), true, false );
	}

	/**
	 * Insight rows from the panel's callable: `[ { label, value } ]`.
	 *
	 * @param int    $object_id Post or term id.
	 * @param string $type      'post' or 'term'.
	 * @return array[]
	 */
	public function insights( $object_id, $type = 'post' ) {

		$callable = $this->declared() ? $this->panel()['insights'] : '';

		if ( ! $callable || ! is_callable( $callable ) ) {
			return array();
		}

		$rows = call_user_func( $callable, (int) $object_id, $this->services, $type );
		$out  = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) && isset( $row['label'], $row['value'] ) && is_scalar( $row['label'] ) && is_scalar( $row['value'] ) ) {
				$out[] = array(
					'label' => (string) $row['label'],
					'value' => (string) $row['value'],
				);
			}
		}

		return $out;
	}

	// ----- Saving. -----

	/**
	 * Can the user edit this object.
	 *
	 * @param int    $object_id Post or term id.
	 * @param string $type      'post' or 'term'.
	 * @return bool
	 */
	protected static function can_edit( $object_id, $type = 'post' ) {

		if ( 'term' === $type ) {
			return current_user_can( 'edit_term', (int) $object_id );
		}

		$cap = 'product' === get_post_type( $object_id ) ? 'edit_product' : 'edit_post';

		return current_user_can( $cap, (int) $object_id );
	}

	/**
	 * The posted panel values (nonce checked), or null.
	 *
	 * @return array|null
	 */
	protected function posted() {

		$prefix = $this->prefix();
		$field  = '_xtfw_pp_' . $prefix;

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce.
		if ( ! isset( $_POST[ $field ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $field ] ) ), 'xtfw_product_panel_' . $prefix ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, decoded and sanitized field by field in decode_posted().
		$json = isset( $_POST['xtfw_pp_json'][ $prefix ] ) && is_string( $_POST['xtfw_pp_json'][ $prefix ] ) ? wp_unslash( $_POST['xtfw_pp_json'][ $prefix ] ) : '';

		return $this->decode_posted( $json );
	}

	/**
	 * Decode a posted panel JSON and sanitize it at once: only the ids of this panel's declared fields
	 * are kept (any other key is dropped), each value is coerced to its field type (from_form()) and
	 * then validated and sanitized by that field's schema (Validator: options, ranges, lengths, kses
	 * for rich text, ids for pickers). Values that fail their field's rules are dropped.
	 *
	 * @param string $json Posted JSON.
	 * @param string $kind Object kind (see in_scope()); '' takes every field.
	 * @return array|null Sanitized values by field id, null when the JSON is not an object.
	 */
	protected function decode_posted( $json, $kind = '' ) {

		$decoded = '' !== $json ? json_decode( $json, true ) : null;

		if ( ! is_array( $decoded ) ) {
			return null;
		}

		$validator = new Validator( $this->field_schema(), $this->services->gate()->is_pro(), $this->modules(), 'native' );
		$result    = $validator->validate( $this->from_form( $decoded, $kind ) );

		return (array) $result['values'];
	}

	/**
	 * Save on the product form.
	 *
	 * @param int $post_id Post id.
	 * @return array|null
	 */
	public function save( $post_id ) {

		if ( ! $this->declared() || ! self::can_edit( $post_id ) ) {
			return null;
		}

		$input = $this->posted();

		if ( null === $input ) {
			return null;
		}

		$result = $this->store( $post_id, $input, 'post', 'post' );

		if ( $result['errors'] && class_exists( 'WC_Admin_Meta_Boxes' ) ) {
			foreach ( $result['errors'] as $message ) {
				\WC_Admin_Meta_Boxes::add_error( $message );
			}
		}

		return $result;
	}

	/**
	 * Save other post types.
	 *
	 * @param int   $post_id Post id.
	 * @param mixed $post    Post.
	 * @return void
	 */
	public function save_other( $post_id, $post = null ) {

		if ( ! is_object( $post ) || 'product' === $post->post_type || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( $this->declared() && in_array( $post->post_type, $this->panel()['post_types'], true ) ) {
			$this->save( $post_id );
		}
	}

	/**
	 * Save on the term add (Ajax) and edit forms.
	 *
	 * @param int    $term_id  Term id.
	 * @param int    $tt_id    Term taxonomy id.
	 * @param string $taxonomy Taxonomy.
	 * @return array|null
	 */
	public function save_term( $term_id, $tt_id = 0, $taxonomy = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Hook signature.

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Presence check only; posted() verifies the nonce.
		if ( ! isset( $_POST[ '_xtfw_pp_' . $this->prefix() ] ) || ! $this->declared() || ! in_array( $taxonomy, $this->panel()['taxonomies'], true ) || ! self::can_edit( $term_id, 'term' ) ) {
			return null;
		}

		$input = $this->posted();

		return null === $input ? null : $this->store( $term_id, $input, 'term', 'term:' . $taxonomy );
	}

	/**
	 * A compact panel in each variation row (fields with `objects` 'variation').
	 *
	 * @param int   $loop           Row index.
	 * @param array $variation_data Variation data.
	 * @param mixed $variation      Variation post.
	 * @return void
	 */
	public function variation_panel( $loop, $variation_data, $variation ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Hook signature.

		if ( ! $this->declared() || ! is_object( $variation ) || ! $this->ids_for( 'variation' ) ) {
			return;
		}

		echo '<div class="xtfw-pp xtfw-pp-variation form-row form-row-full">' . $this->mount( (int) $variation->ID, 'post', 'variation', array( 'loop' => (int) $loop ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in mount().
	}

	/**
	 * Save a variation row's panel (WooCommerce's Ajax "Save changes" and the product form).
	 *
	 * @param int $variation_id Variation id.
	 * @param int $i            Row index.
	 * @return array|null
	 */
	public function save_variation( $variation_id, $i ) {

		$prefix = $this->prefix();
		$nonce  = '_xtfw_pp_var_' . $prefix;

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce.
		if ( ! $this->declared() || ! isset( $_POST[ $nonce ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce ] ) ), 'xtfw_product_panel_var_' . $prefix ) || ! self::can_edit( $variation_id ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, decoded and sanitized field by field in decode_posted().
		$json   = isset( $_POST['xtfw_pp_var'][ $prefix ][ $i ] ) && is_string( $_POST['xtfw_pp_var'][ $prefix ][ $i ] ) ? wp_unslash( $_POST['xtfw_pp_var'][ $prefix ][ $i ] ) : '';
		$values = $this->decode_posted( $json, 'variation' );

		if ( ! is_array( $values ) ) {
			return null;
		}

		$result = $this->store( (int) $variation_id, $values, 'post', 'variation' );

		if ( $result['errors'] && class_exists( 'WC_Admin_Meta_Boxes' ) ) {
			foreach ( $result['errors'] as $message ) {
				\WC_Admin_Meta_Boxes::add_error( $message );
			}
		}

		return $result;
	}

	/**
	 * Removed in 3.0.0.36 (the app draws the panel). Kept as a stub while plugin code still
	 * calls it prints nothing instead of failing; declare `taxonomies` (and `load`/`save`) instead.
	 *
	 * @deprecated 3.0.0.36
	 * @return string
	 */
	public function field_html() {
		_doing_it_wrong( __METHOD__, 'The panel is drawn by the admin app: use product_panel `taxonomies` (and `load`/`save`).', '3.0.0.36' );
		return '';
	}

	// ----- Actions. -----

	/**
	 * Register `POST /xtfw/v1/{slug}/panel/action`.
	 *
	 * @return void
	 */
	public function register_routes() {

		register_rest_route(
			Controller::NAMESPACE_V1,
			'/' . $this->services->plugin()->slug() . '/panel/action',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_action' ),
				'permission_callback' => function ( $request ) {
					return self::can_edit( (int) $request['object_id'], (string) $request['object_type'] );
				},
				'args'                => array(
					'action'      => array(
						'type'     => 'string',
						'required' => true,
					),
					'object_id'   => array(
						'type'     => 'integer',
						'required' => true,
					),
					'object_type' => array(
						'type'    => 'string',
						'enum'    => array( 'post', 'term' ),
						'default' => 'post',
					),
				),
			)
		);
	}

	/**
	 * REST: run an action in place.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_action( $request ) {

		$type    = 'term' === $request['object_type'] ? 'term' : 'post';
		$id      = (int) $request['object_id'];
		$outcome = $this->run_action( sanitize_key( (string) $request['action'] ), $id, $type );

		if ( ! $outcome['ok'] ) {
			return new \WP_Error( 'xtfw_panel_action', $outcome['message'], array( 'status' => 400 ) );
		}

		$outcome['insights'] = $this->insights( $id, $type );

		return rest_ensure_response( $outcome );
	}

	/**
	 * Run an action: capability, licence and module checks, then `callback( $object_id, $services, $type )`.
	 *
	 * @param string $action_id Action id.
	 * @param int    $object_id Post or term id.
	 * @param string $type      'post' or 'term'.
	 * @return array{ok:bool,message:string}
	 */
	public function run_action( $action_id, $object_id, $type = 'post' ) {

		$panel  = $this->panel();
		$action = $panel && isset( $panel['actions'][ $action_id ] ) ? $panel['actions'][ $action_id ] : null;

		if ( ! $action ) {
			return self::outcome( false, __( 'Unknown action.', 'xt-framework' ) );
		}

		if ( ! $object_id || ! self::can_edit( $object_id, $type ) ) {
			return self::outcome( false, __( 'Sorry, you are not allowed to do that.', 'xt-framework' ) );
		}

		$reason = $this->lock_reason( $action );

		if ( 'locked' === $reason ) {
			$locked = \XTFW\Access\Gate::lock_error( 'action' );
			return self::outcome( false, $locked ? $locked->get_error_message() : '' );
		}

		if ( 'module' === $reason ) {
			return self::outcome( false, __( 'Turn on the module this needs first.', 'xt-framework' ) );
		}

		if ( ! is_callable( $action['callback'] ) ) {
			return self::outcome( false, __( 'This action is not available.', 'xt-framework' ) );
		}

		$result = call_user_func( $action['callback'], (int) $object_id, $this->services, $type );

		if ( is_wp_error( $result ) ) {
			return self::outcome( false, $result->get_error_message() );
		}

		if ( false === $result ) {
			/* translators: %s: action label. */
			return self::outcome( false, sprintf( __( '%s did not finish.', 'xt-framework' ), $action['label'] ) );
		}

		/* translators: %s: action label. */
		return self::outcome( true, is_string( $result ) && '' !== $result ? $result : sprintf( __( '%s: done.', 'xt-framework' ), $action['label'] ) );
	}

	/**
	 * Outcome.
	 *
	 * @param bool   $ok      Success.
	 * @param string $message Message.
	 * @return array
	 */
	protected static function outcome( $ok, $message ) {
		return array(
			'ok'      => (bool) $ok,
			'message' => (string) $message,
		);
	}
}
