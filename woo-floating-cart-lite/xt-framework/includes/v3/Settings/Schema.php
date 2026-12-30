<?php
/**
 * Settings schema.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

use XTFW\Core\Plugin_Context;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One declaration drives storage, defaults, validation, the admin app, the preview and the wizard.
 *
 * The constructor normalizes the plugin's array (docs/framework-3.md 4.1–4.3) and records
 * declaration problems in errors() instead of failing, so a typo never takes a store down.
 */
class Schema {

	/**
	 * Storage types.
	 */
	const STORAGE_TYPES = array( 'native', 'array', 'per-field' );

	/**
	 * Codecs a field may declare.
	 */
	const CODECS = array( 'xirki-color-alpha', 'xirki-typography', 'xirki-dimensions', 'xirki-repeater', 'yes-no', 'one-zero', 'keyed-map' );

	/**
	 * Objects an event can refer to.
	 */
	const EVENT_OBJECTS = array( 'product', 'post', 'order', 'user', 'term', 'none' );

	/**
	 * Report types.
	 */
	const REPORT_TYPES = array( 'top', 'series', 'totals', 'attribution', 'funnel' );

	/**
	 * Plugin.
	 *
	 * @var Plugin_Context
	 */
	protected $plugin;

	/**
	 * Field types.
	 *
	 * @var Field_Types
	 */
	protected $types;

	/**
	 * Original declaration.
	 *
	 * @var array
	 */
	protected $raw;

	/**
	 * Schema version.
	 *
	 * @var int
	 */
	protected $version = 1;

	/**
	 * Normalized storage.
	 *
	 * @var array{type:string,option:string,prefix:string}
	 */
	protected $storage;

	/**
	 * Groups by id.
	 *
	 * @var array<string,array>
	 */
	protected $groups = array();

	/**
	 * Sections by id, in declaration order.
	 *
	 * @var array<string,array>
	 */
	protected $sections = array();

	/**
	 * Fields by id, in declaration order.
	 *
	 * @var array<string,array>
	 */
	protected $fields = array();

	/**
	 * Modules by id.
	 *
	 * @var array<string,array>
	 */
	protected $modules = array();

	/**
	 * Preview declaration.
	 *
	 * @var array
	 */
	protected $preview = array();

	/**
	 * Wizard declaration.
	 *
	 * @var array
	 */
	protected $wizard = array();

	/**
	 * Names of what Pro adds, for a free build's Compare Free and Pro page (names only: the free
	 * build contains no Pro setting).
	 *
	 * @var string[]
	 */
	protected $pro_features = array();

	/**
	 * "Get started" checklist items by id (done_if callbacks stay here, never in the JSON).
	 *
	 * @var array<string,array>
	 */
	protected $checklist = array();

	/**
	 * Checklist state resolver: fn( array $items ) → `{ done: { id: bool }, dismissed: bool }`.
	 * Set by XTFW\Core\Services (XTFW\Admin\Checklist::state()).
	 *
	 * @var callable|null
	 */
	protected $checklist_state;

	/**
	 * Declared events by id.
	 *
	 * @var array<string,array>
	 */
	protected $events = array();

	/**
	 * Reports by id.
	 *
	 * @var array<string,array>
	 */
	protected $reports = array();

	/**
	 * Analytics options.
	 *
	 * @var array{retention_days:int,ga4:bool,attribution_days:int}
	 */
	protected $analytics = array();

	/**
	 * Emails by id.
	 *
	 * @var array<string,array>
	 */
	protected $emails = array();

	/**
	 * Product edit panel (`product_panel`), normalized; empty when not declared.
	 *
	 * @var array
	 */
	protected $product_panel = array();

	/**
	 * Admin app options (`admin`): `{ home }`, the route the plugin page opens on when the URL has no hash.
	 *
	 * @var array{home:string}
	 */
	protected $admin = array( 'home' => '' );

	/**
	 * Translation options (`i18n`): `{ mode: strings|config }` (XTFW\I18n\Translator).
	 *
	 * @var array{mode:string}
	 */
	protected $i18n = array( 'mode' => 'strings' );

	/**
	 * Personal data declarations (`privacy`): `{ policy, data: [ … ] }` (XTFW\Privacy\Privacy).
	 *
	 * @var array{policy:mixed,data:array[]}
	 */
	protected $privacy = array(
		'policy' => '',
		'data'   => array(),
	);

	/**
	 * Declaration problems.
	 *
	 * @var string[]
	 */
	protected $errors = array();

	/**
	 * Lazy option lists resolved in this request, by callable key (see options_of()).
	 *
	 * @var array<string,array[]>
	 */
	protected static $lazy_options = array();

	/**
	 * Lazy option callables that failed and were logged in this request.
	 *
	 * @var array<string,bool>
	 */
	protected static $lazy_failed = array();

	/**
	 * Constructor.
	 *
	 * @param array            $schema Declaration.
	 * @param Plugin_Context   $plugin Plugin.
	 * @param Field_Types|null $types  Field types.
	 */
	public function __construct( array $schema, Plugin_Context $plugin, $types = null ) {

		$this->raw    = $schema;
		$this->plugin = $plugin;
		$this->types  = $types instanceof Field_Types ? $types : new Field_Types();

		$this->normalize();
	}

	/**
	 * Read a declaration: an array, a PHP file returning one, or a JSON file.
	 *
	 * @param mixed $source Array or file path.
	 * @return array Empty when it cannot be read.
	 */
	public static function read( $source ) {

		if ( is_array( $source ) ) {
			return $source;
		}

		if ( ! is_string( $source ) || '' === $source || ! is_readable( $source ) ) {
			return array();
		}

		if ( '.json' === substr( $source, -5 ) ) {
			$data = json_decode( (string) file_get_contents( $source ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
			return is_array( $data ) ? $data : array();
		}

		$data = include $source;

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Settings navigation from one map (docs/framework-3-api.md §10.25): section groups, the group
	 * and essential flag of each field, and menu details of options, without touching every field
	 * declaration. Run it after merge_pro() so Pro fields get their place too.
	 *
	 * $nav = array(
	 *   'sections' => array( '<section>' => array( array( 'id', 'label', 'description'?, 'fields' => ids, 'essential' => ids ) ) ),
	 *   'options'  => array( '<field>' => array( 'descriptions' => value => text, 'icons' => value => icon ) ),
	 * )
	 *
	 * A listed id also places its per-device variants (`<id>_desktop|_tablet|_mobile|_phone`, or a
	 * field whose `screen_group` is the id). What a field or section declares itself wins.
	 *
	 * @param array $declaration Declaration.
	 * @param array $nav         Navigation map.
	 * @return array
	 */
	public static function with_navigation( array $declaration, array $nav ) {

		$sections = isset( $nav['sections'] ) && is_array( $nav['sections'] ) ? $nav['sections'] : array();
		$options  = isset( $nav['options'] ) && is_array( $nav['options'] ) ? $nav['options'] : array();
		$place    = array();

		foreach ( $sections as $section_id => $groups ) {
			foreach ( (array) $groups as $group ) {
				if ( ! is_array( $group ) || empty( $group['id'] ) ) {
					continue;
				}
				$essential = isset( $group['essential'] ) ? array_flip( (array) $group['essential'] ) : array();
				foreach ( isset( $group['fields'] ) ? (array) $group['fields'] : array() as $field_id ) {
					$place[ (string) $field_id ] = array( (string) $group['id'], isset( $essential[ $field_id ] ) );
				}
				foreach ( array_keys( $essential ) as $field_id ) {
					if ( ! isset( $place[ (string) $field_id ] ) ) {
						$place[ (string) $field_id ] = array( (string) $group['id'], true );
					}
				}
			}
		}

		if ( isset( $declaration['sections'] ) && is_array( $declaration['sections'] ) ) {
			foreach ( $declaration['sections'] as $index => $section ) {
				$id = is_array( $section ) && isset( $section['id'] ) ? (string) $section['id'] : '';
				if ( '' === $id || ! isset( $sections[ $id ] ) || ! empty( $section['groups'] ) ) {
					continue;
				}
				$declaration['sections'][ $index ]['groups'] = array_values(
					array_map(
						function ( $group ) {
							return array_intersect_key( $group, array_flip( array( 'id', 'label', 'title', 'description' ) ) );
						},
						array_filter( (array) $sections[ $id ], 'is_array' )
					)
				);
			}
		}

		if ( isset( $declaration['fields'] ) && is_array( $declaration['fields'] ) ) {
			foreach ( $declaration['fields'] as $index => $field ) {
				if ( ! is_array( $field ) || empty( $field['id'] ) ) {
					continue;
				}
				$id   = (string) $field['id'];
				$base = isset( $field['screen_group'] ) && is_string( $field['screen_group'] ) && '' !== $field['screen_group']
					? $field['screen_group']
					: preg_replace( '/_(desktop|tablet|mobile|phone)$/', '', $id );
				$at   = isset( $place[ $id ] ) ? $place[ $id ] : ( isset( $place[ $base ] ) ? $place[ $base ] : null );
				if ( $at ) {
					if ( ! isset( $field['group'] ) ) {
						$declaration['fields'][ $index ]['group'] = $at[0];
					}
					if ( ! isset( $field['essential'] ) && $at[1] ) {
						$declaration['fields'][ $index ]['essential'] = true;
					}
				}
				$details = isset( $options[ $id ] ) ? $options[ $id ] : null;
				if ( is_array( $details ) ) {
					if ( ! isset( $field['option_descriptions'] ) && ! empty( $details['descriptions'] ) ) {
						$declaration['fields'][ $index ]['option_descriptions'] = (array) $details['descriptions'];
					}
					if ( ! isset( $field['option_icons'] ) && ! empty( $details['icons'] ) ) {
						$declaration['fields'][ $index ]['option_icons'] = (array) $details['icons'];
					}
				}
			}
		}

		return $declaration;
	}

	/**
	 * Merge a plugin's Pro declaration into its base declaration.
	 *
	 * Pro settings live in their own file inside a folder the free build does not contain (the plugin's
	 * `@fs_premium_only` paths, e.g. includes/pro/settings-schema.php), so free and WordPress.org
	 * builds carry no Pro setting at all. The base schema file merges it when the file exists:
	 *
	 * - groups, modules, sections, fields, reports, emails, events, checklist, product_panel
	 *   fields/actions and preview parts/states: items are inserted after the item whose id is their `xtfw_after` ('' = first,
	 *   unknown = last), so the merged order matches the order the settings were designed in;
	 * - options: `{ field, after, key?, option }` items add a choice to a base field, after the choice
	 *   `after` ('' = first); `key` is the value for `value => option` lists, absent for plain lists;
	 * - any other key: set when the base has none, merged when both are arrays.
	 *
	 * @param array $base Base declaration.
	 * @param array $pro  Pro declaration.
	 * @return array
	 */
	public static function merge_pro( array $base, array $pro ) {

		$lists = array( 'groups', 'modules', 'sections', 'fields', 'reports', 'emails', 'events', 'checklist' );

		foreach ( $pro as $key => $value ) {
			if ( 'options' === $key || 'pro_features' === $key ) {
				continue;
			}
			if ( in_array( $key, $lists, true ) && is_array( $value ) ) {
				$base[ $key ] = self::insert_items( isset( $base[ $key ] ) && is_array( $base[ $key ] ) ? $base[ $key ] : array(), $value );
			} elseif ( in_array( $key, array( 'product_panel', 'preview' ), true ) && is_array( $value ) ) {
				$panel = isset( $base[ $key ] ) && is_array( $base[ $key ] ) ? $base[ $key ] : array();
				foreach ( $value as $part => $items ) {
					if ( in_array( $part, array( 'fields', 'actions', 'parts', 'states' ), true ) && is_array( $items ) ) {
						$panel[ $part ] = self::insert_items( isset( $panel[ $part ] ) && is_array( $panel[ $part ] ) ? $panel[ $part ] : array(), $items );
					} else {
						$panel[ $part ] = $items;
					}
				}
				$base[ $key ] = $panel;
			} elseif ( isset( $base[ $key ] ) && is_array( $base[ $key ] ) && is_array( $value ) ) {
				$base[ $key ] = array_replace_recursive( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}

		if ( ! empty( $pro['options'] ) && is_array( $pro['options'] ) && ! empty( $base['fields'] ) ) {
			foreach ( $pro['options'] as $add ) {
				if ( ! is_array( $add ) || empty( $add['field'] ) || ! array_key_exists( 'option', $add ) ) {
					continue;
				}
				foreach ( $base['fields'] as $i => $field ) {
					if ( is_array( $field ) && isset( $field['id'] ) && $field['id'] === $add['field'] ) {
						$options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
						$after   = isset( $add['after'] ) ? $add['after'] : null;
						$base['fields'][ $i ]['options'] = array_key_exists( 'key', $add )
							? self::insert_keyed( $options, $add['key'], $add['option'], $after )
							: self::insert_listed( $options, $add['option'], $after );
						break;
					}
				}
			}
		}

		// Pro builds list the real Pro settings, so the free build's names-only list is not needed.
		unset( $base['pro_features'] );

		return $base;
	}

	/**
	 * Insert items after the item named by their `xtfw_after`.
	 *
	 * @param array $list  Items.
	 * @param array $items Items to add.
	 * @return array
	 */
	protected static function insert_items( array $list, array $items ) {

		$list = array_values( $list );

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$after = array_key_exists( 'xtfw_after', $item ) ? (string) $item['xtfw_after'] : null;
			unset( $item['xtfw_after'] );
			$at = count( $list );
			if ( '' === $after ) {
				$at = 0;
			} elseif ( null !== $after ) {
				foreach ( $list as $i => $existing ) {
					if ( is_array( $existing ) && isset( $existing['id'] ) && (string) $existing['id'] === $after ) {
						$at = $i + 1;
						break;
					}
				}
			}
			array_splice( $list, $at, 0, array( $item ) );
		}

		return $list;
	}

	/**
	 * Insert `key => option` after the key `after` ('' = first, unknown = last), keeping keys.
	 *
	 * @param array      $options Options.
	 * @param int|string $key     Value.
	 * @param mixed      $option  Label or option array.
	 * @param mixed      $after   Previous value.
	 * @return array
	 */
	protected static function insert_keyed( array $options, $key, $option, $after ) {

		$out  = array();
		$done = false;

		if ( '' === $after ) {
			$out[ $key ] = $option;
			$done        = true;
		}
		foreach ( $options as $k => $v ) {
			$out[ $k ] = $v;
			if ( ! $done && null !== $after && (string) $k === (string) $after ) {
				$out[ $key ] = $option;
				$done        = true;
			}
		}
		if ( ! $done ) {
			$out[ $key ] = $option;
		}

		return $out;
	}

	/**
	 * Insert an option into a plain list after the option whose value is `after`.
	 *
	 * @param array $options Options.
	 * @param mixed $option  Option.
	 * @param mixed $after   Previous value.
	 * @return array
	 */
	protected static function insert_listed( array $options, $option, $after ) {

		$options = array_values( $options );
		$at      = count( $options );

		if ( '' === $after ) {
			$at = 0;
		} elseif ( null !== $after ) {
			foreach ( $options as $i => $existing ) {
				$value = is_array( $existing ) && isset( $existing['value'] ) ? $existing['value'] : $existing;
				if ( (string) $value === (string) $after ) {
					$at = $i + 1;
					break;
				}
			}
		}
		array_splice( $options, $at, 0, array( $option ) );

		return $options;
	}

	// ----- Normalization. -----

	/**
	 * Normalize the whole declaration.
	 *
	 * @return void
	 */
	protected function normalize() {

		$schema = $this->raw;

		$this->version = isset( $schema['version'] ) ? max( 1, (int) $schema['version'] ) : 1;
		$this->storage = $this->normalize_storage( $schema );

		foreach ( $this->items( $schema, 'groups' ) as $group ) {
			if ( empty( $group['id'] ) ) {
				$this->errors[] = 'groups: an item has no id';
				continue;
			}
			$this->groups[ (string) $group['id'] ] = array_merge( array( 'title' => '' ), $group, array( 'id' => (string) $group['id'] ) );
		}

		foreach ( $this->items( $schema, 'modules' ) as $module ) {
			$this->add_module( $module );
		}

		foreach ( $this->items( $schema, 'sections' ) as $section ) {
			$this->add_section( $section );
		}

		foreach ( $this->items( $schema, 'fields' ) as $field ) {
			$this->add_field( $field );
		}

		$this->screen_groups();

		// Free builds contain no Pro item (Schema::merge_pro()); one left in a base file is dropped.
		if ( $this->plugin->is_wporg() ) {
			$this->drop_pro();
		}

		$this->check_references();

		$this->pro_features = array_values( array_filter( array_map( 'strval', isset( $schema['pro_features'] ) ? (array) $schema['pro_features'] : array() ) ) );

		$this->preview = $this->normalize_preview( isset( $schema['preview'] ) && is_array( $schema['preview'] ) ? $schema['preview'] : array() );
		$this->preview_defaults();
		$this->wizard = $this->normalize_wizard( isset( $schema['wizard'] ) && is_array( $schema['wizard'] ) ? $schema['wizard'] : array() );

		foreach ( $this->items( $schema, 'checklist' ) as $item ) {
			$this->add_checklist_item( $item );
		}

		foreach ( $this->items( $schema, 'events' ) as $event ) {
			$this->add_event( $event );
		}

		// Emails before reports: a `funnel` report names an email.
		foreach ( $this->items( $schema, 'emails' ) as $email ) {
			$this->add_email( $email );
		}

		foreach ( $this->items( $schema, 'reports' ) as $report ) {
			$this->add_report( $report );
		}

		if ( isset( $schema['product_panel'] ) && is_array( $schema['product_panel'] ) ) {
			$this->product_panel = $this->normalize_product_panel( $schema['product_panel'] );
		}

		$this->analytics = $this->normalize_analytics( isset( $schema['analytics'] ) && is_array( $schema['analytics'] ) ? $schema['analytics'] : array() );
		$this->admin     = $this->normalize_admin( isset( $schema['admin'] ) ? $schema['admin'] : array() );
		$this->i18n      = $this->normalize_i18n( isset( $schema['i18n'] ) ? $schema['i18n'] : array() );
		$this->privacy   = $this->normalize_privacy( isset( $schema['privacy'] ) ? $schema['privacy'] : array() );
	}

	/**
	 * Remove Pro modules, sections, fields and choices (a free build).
	 *
	 * @return void
	 */
	protected function drop_pro() {

		foreach ( $this->modules as $id => $module ) {
			if ( 'pro' === $module['tier'] ) {
				unset( $this->modules[ $id ] );
			}
		}

		foreach ( $this->sections as $id => $section ) {
			if ( 'pro' === $section['tier'] || ( '' !== $section['module'] && ! isset( $this->modules[ $section['module'] ] ) ) ) {
				unset( $this->sections[ $id ] );
			}
		}

		foreach ( $this->fields as $id => $field ) {
			if ( 'pro' === $field['tier']
				|| ( '' !== $field['section'] && ! isset( $this->sections[ $field['section'] ] ) )
				|| ( '' !== $field['module'] && ! isset( $this->modules[ $field['module'] ] ) ) ) {
				unset( $this->fields[ $id ] );
				continue;
			}
			if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
				$this->fields[ $id ]['options'] = $this->free_options( $field['options'] );
			}
		}
	}

	/**
	 * Per-device variants of one setting (the 2.x Customizer's `screen` fields): `position`,
	 * `position_tablet`, `position_mobile` (or `x_desktop` / `x_mobile`) in the same section. The admin
	 * shows the variant of the preview's device under one label with a device switch. Each variant
	 * gets `screen` (desktop|tablet|mobile), `screen_group` (the shared id) and `screen_label` (the
	 * label without its "(desktop)" suffix). A schema can set `screen` and `screen_group` itself.
	 */
	protected function screen_groups() {

		$groups = array();

		foreach ( $this->fields as $id => $field ) {
			$screen = isset( $field['screen'] ) ? strtolower( (string) $field['screen'] ) : '';
			$group  = isset( $field['screen_group'] ) ? (string) $field['screen_group'] : '';

			if ( '' === $screen && preg_match( '/^(.+)_(desktop|tablet|mobile)$/', $id, $m ) ) {
				$group  = $m[1];
				$screen = $m[2];
			}
			if ( ! in_array( $screen, array( 'desktop', 'tablet', 'mobile' ), true ) ) {
				continue;
			}
			$group = '' !== $group ? $group : $id;
			$key   = $field['section'] . '|' . $group;
			if ( ! isset( $groups[ $key ][ $screen ] ) ) {
				$groups[ $key ][ $screen ] = $id;
			}
		}

		// The unsuffixed id is the desktop variant when the group has tablet or mobile ones.
		foreach ( $groups as $key => $members ) {
			list( $section, $group ) = explode( '|', $key, 2 );
			if ( ! isset( $members['desktop'] ) && isset( $this->fields[ $group ] ) && $this->fields[ $group ]['section'] === $section && empty( $this->fields[ $group ]['responsive'] ) ) {
				$groups[ $key ]['desktop'] = $group;
			}
		}

		foreach ( $groups as $key => $members ) {
			if ( count( $members ) < 2 || ! isset( $members['desktop'] ) ) {
				continue;
			}
			$group = explode( '|', $key, 2 )[1];
			$label = $this->fields[ $members['desktop'] ]['label'];
			$label = trim( (string) preg_replace( '/\s*\([^()]*\)\s*$/u', '', (string) $label ) );
			foreach ( $members as $screen => $id ) {
				$this->fields[ $id ]['screen']       = $screen;
				$this->fields[ $id ]['screen_group'] = $group;
				$this->fields[ $id ]['screen_label'] = '' !== $label ? $label : $this->fields[ $id ]['label'];
			}
		}
	}

	/**
	 * Translation options: `mode` `strings` (default: the framework registers the translatable values with
	 * WPML String Translation and Polylang and translates them on front-end reads) or `config` (the plugin
	 * ships the generated wpml-config.xml, so WPML and Polylang translate the options themselves and the
	 * framework registers and translates nothing).
	 *
	 * @param mixed $i18n Declaration.
	 * @return array{mode:string}
	 */
	protected function normalize_i18n( $i18n ) {

		$out = array( 'mode' => 'strings' );

		if ( ! is_array( $i18n ) ) {
			$this->errors[] = 'i18n: must be an array';
			return $out;
		}

		if ( isset( $i18n['mode'] ) ) {
			if ( in_array( $i18n['mode'], array( 'strings', 'config' ), true ) ) {
				$out['mode'] = $i18n['mode'];
			} else {
				$this->errors[] = sprintf( 'i18n: unknown mode "%s", using strings', is_scalar( $i18n['mode'] ) ? (string) $i18n['mode'] : gettype( $i18n['mode'] ) );
			}
		}

		return $out;
	}

	/**
	 * Personal data: `policy` (privacy policy text, or a callable returning it) and `data`, a list of
	 * declarations the framework exports and erases (XTFW\Privacy\Privacy):
	 *
	 * - `table`: `{ table: 'xt_wishlist_lists' | Db\Table class, user_column?, email_column?, id_column: 'id',
	 *   columns?: { column: label }, erase: delete|anonymize|retain, anonymize?: { column: value } }`;
	 * - `user_meta`: `{ key | keys, erase: delete|retain }`;
	 * - `post_meta`: `{ key | keys, post_type?, match: author|value, erase: delete|retain }`;
	 * - `events`: the plugin's rows in the framework events table (`erase: anonymize|delete|retain`);
	 * - `unsubscribes`: the plugin's email unsubscribe records (`erase: retain|delete`);
	 * - `callback`: `{ exporter?: callable( $email, $page, $user ), eraser?: callable( $email, $page, $user ) }`
	 *   returning WordPress's exporter / eraser shapes.
	 *
	 * Every declaration takes `id` ([a-z0-9_-], unique; default `<type>-<n>`) and `label`.
	 *
	 * @param mixed $privacy Declaration.
	 * @return array{policy:mixed,data:array[]}
	 */
	protected function normalize_privacy( $privacy ) {

		$out = array(
			'policy' => '',
			'data'   => array(),
		);

		if ( ! is_array( $privacy ) ) {
			$this->errors[] = 'privacy: must be an array';
			return $out;
		}

		if ( isset( $privacy['policy'] ) && ( is_string( $privacy['policy'] ) || is_callable( $privacy['policy'] ) ) ) {
			$out['policy'] = $privacy['policy'];
		}

		$erase = array(
			'table'        => array( 'delete', 'anonymize', 'retain' ),
			'user_meta'    => array( 'delete', 'retain' ),
			'post_meta'    => array( 'delete', 'retain' ),
			'events'       => array( 'anonymize', 'delete', 'retain' ),
			'unsubscribes' => array( 'retain', 'delete' ),
			'callback'     => array( 'callback' ),
		);

		foreach ( isset( $privacy['data'] ) && is_array( $privacy['data'] ) ? array_values( $privacy['data'] ) : array() as $n => $item ) {

			$type = is_array( $item ) && isset( $item['type'] ) && is_string( $item['type'] ) ? $item['type'] : '';

			if ( ! isset( $erase[ $type ] ) ) {
				$this->errors[] = sprintf( 'privacy: data item %d has unknown type "%s" (ignored)', $n + 1, $type );
				continue;
			}

			$id = isset( $item['id'] ) && is_string( $item['id'] ) ? $item['id'] : str_replace( '_', '-', $type ) . '-' . ( $n + 1 );

			if ( ! preg_match( '/^[a-z0-9_-]{1,40}$/', $id ) || isset( $out['data'][ $id ] ) ) {
				$this->errors[] = sprintf( 'privacy: data id "%s" must be unique, 1-40 lowercase letters, digits, _ or - (ignored)', $id );
				continue;
			}

			$item = array_merge(
				array(
					'label' => $id,
					'erase' => $erase[ $type ][0],
				),
				$item,
				array(
					'id'   => $id,
					'type' => $type,
				)
			);

			if ( ! in_array( $item['erase'], $erase[ $type ], true ) ) {
				$this->errors[] = sprintf( 'privacy: "%s" cannot erase with "%s", using %s', $id, is_scalar( $item['erase'] ) ? (string) $item['erase'] : '?', $erase[ $type ][0] );
				$item['erase']  = $erase[ $type ][0];
			}

			$item['label'] = (string) $item['label'];
			$item          = $this->normalize_privacy_item( $item );

			if ( null !== $item ) {
				$out['data'][ $id ] = $item;
			}
		}

		return $out;
	}

	/**
	 * Type keys of one privacy declaration; null (with an error) when it cannot work.
	 *
	 * @param array $item Declaration with id, type, label and erase.
	 * @return array|null
	 */
	protected function normalize_privacy_item( array $item ) {

		$id = $item['id'];

		switch ( $item['type'] ) {

			case 'table':
				$table = isset( $item['table'] ) && is_string( $item['table'] ) ? $item['table'] : '';
				if ( '' === $table || ( ! preg_match( '/^[A-Za-z0-9_]{1,64}$/', $table ) && ! is_subclass_of( $table, 'XTFW\\Db\\Table' ) ) ) {
					$this->errors[] = sprintf( 'privacy: "%s" needs a table name (without the site prefix) or an XTFW\\Db\\Table class (ignored)', $id );
					return null;
				}
				foreach ( array( 'user_column', 'email_column' ) as $key ) {
					$item[ $key ] = isset( $item[ $key ] ) && is_string( $item[ $key ] ) && preg_match( '/^[A-Za-z0-9_]{1,64}$/', $item[ $key ] ) ? $item[ $key ] : '';
				}
				if ( '' === $item['user_column'] && '' === $item['email_column'] ) {
					$this->errors[] = sprintf( 'privacy: "%s" needs a user_column or an email_column (ignored)', $id );
					return null;
				}
				$item['id_column'] = isset( $item['id_column'] ) && is_string( $item['id_column'] ) && preg_match( '/^[A-Za-z0-9_]{1,64}$/', $item['id_column'] ) ? $item['id_column'] : 'id';
				$columns           = array();
				foreach ( isset( $item['columns'] ) && is_array( $item['columns'] ) ? $item['columns'] : array() as $column => $label ) {
					if ( is_int( $column ) ) {
						$column = (string) $label;
					}
					if ( preg_match( '/^[A-Za-z0-9_]{1,64}$/', (string) $column ) ) {
						$columns[ (string) $column ] = (string) $label;
					}
				}
				$item['columns']   = $columns;
				$item['anonymize'] = isset( $item['anonymize'] ) && is_array( $item['anonymize'] ) ? array_filter(
					$item['anonymize'],
					function ( $value, $column ) {
						return is_string( $column ) && preg_match( '/^[A-Za-z0-9_]{1,64}$/', $column ) && ( is_scalar( $value ) || null === $value );
					},
					ARRAY_FILTER_USE_BOTH
				) : array();
				return $item;

			case 'user_meta':
			case 'post_meta':
				$keys = array();
				foreach ( array_merge( isset( $item['key'] ) ? (array) $item['key'] : array(), isset( $item['keys'] ) ? (array) $item['keys'] : array() ) as $key ) {
					if ( is_string( $key ) && '' !== $key ) {
						$keys[] = $key;
					}
				}
				if ( ! $keys ) {
					$this->errors[] = sprintf( 'privacy: "%s" needs a key or keys (ignored)', $id );
					return null;
				}
				$item['keys'] = array_values( array_unique( $keys ) );
				unset( $item['key'] );
				if ( 'post_meta' === $item['type'] ) {
					$item['post_type'] = isset( $item['post_type'] ) ? array_values( array_filter( array_map( 'strval', (array) $item['post_type'] ) ) ) : array();
					$item['match']     = isset( $item['match'] ) && 'value' === $item['match'] ? 'value' : 'author';
				}
				return $item;

			case 'callback':
				$item['exporter'] = isset( $item['exporter'] ) && is_callable( $item['exporter'] ) ? $item['exporter'] : null;
				$item['eraser']   = isset( $item['eraser'] ) && is_callable( $item['eraser'] ) ? $item['eraser'] : null;
				if ( ! $item['exporter'] && ! $item['eraser'] ) {
					$this->errors[] = sprintf( 'privacy: "%s" needs an exporter or an eraser callable (ignored)', $id );
					return null;
				}
				return $item;
		}

		return $item;
	}

	/**
	 * Admin app options: `home` is the route (as in the URL hash, without `#/`) the plugin page opens
	 * on when the URL has no hash, e.g. `library` (an extension route), `insights` or `settings/button`.
	 * `short_name` is the plugin's name in the header; `tabs` moves the app's own tabs or takes them out of
	 * the row: `array( 'modules' => array( 'order' => 60, 'hidden' => true ) )`. Both are only there when set.
	 *
	 * @param mixed $admin Declaration.
	 * @return array{home:string,short_name?:string,tabs?:array}
	 */
	protected function normalize_admin( $admin ) {

		$out = array( 'home' => '' );

		if ( ! is_array( $admin ) ) {
			$this->errors[] = 'admin: must be an array';
			return $out;
		}

		if ( isset( $admin['home'] ) && '' !== $admin['home'] ) {
			$home = is_string( $admin['home'] ) ? ltrim( trim( $admin['home'] ), '#/' ) : '';
			if ( preg_match( '#^[a-z0-9][a-z0-9_-]*(/[A-Za-z0-9_-]+)?(\?[A-Za-z0-9_=&.%-]*)?$#', $home ) ) {
				$out['home'] = $home;
			} else {
				$this->errors[] = 'admin: home must be a route such as "library" or "settings/<section>"';
			}
		}

		if ( isset( $admin['short_name'] ) && is_string( $admin['short_name'] ) && '' !== trim( $admin['short_name'] ) ) {
			$out['short_name'] = trim( $admin['short_name'] );
		}

		foreach ( isset( $admin['tabs'] ) ? (array) $admin['tabs'] : array() as $id => $tab ) {
			if ( ! in_array( $id, array( 'settings', 'modules', 'insights', 'tools' ), true ) || ! is_array( $tab ) ) {
				$this->errors[] = 'admin: tabs takes settings, modules, insights and tools, each array( order, hidden )';
				continue;
			}
			$clean = array();
			if ( isset( $tab['order'] ) && is_numeric( $tab['order'] ) ) {
				$clean['order'] = (int) $tab['order'];
			}
			if ( ! empty( $tab['hidden'] ) ) {
				$clean['hidden'] = true;
			}
			if ( $clean ) {
				$out['tabs'][ $id ] = $clean;
			}
		}

		return $out;
	}

	/**
	 * Add a declared event: `{ id, label, object: product|order|user|term|none, ga4 }`.
	 *
	 * @param array $event Event.
	 * @return void
	 */
	protected function add_event( array $event ) {

		$id = isset( $event['id'] ) && is_string( $event['id'] ) ? $event['id'] : '';

		if ( ! preg_match( '/^[a-z0-9_-]{1,40}$/', $id ) ) {
			$this->errors[] = sprintf( 'events: id "%s" must be 1-40 lowercase letters, digits, _ or -', $id );
			return;
		}

		if ( isset( $this->events[ $id ] ) ) {
			$this->errors[] = sprintf( 'events: duplicate id "%s"', $id );
			return;
		}

		$object = isset( $event['object'] ) ? (string) $event['object'] : 'none';

		if ( ! in_array( $object, self::EVENT_OBJECTS, true ) ) {
			$this->errors[] = sprintf( 'events: "%s" has unknown object "%s", using none', $id, $object );
			$object         = 'none';
		}

		$this->events[ $id ] = array(
			'id'     => $id,
			'label'  => isset( $event['label'] ) ? (string) $event['label'] : $id,
			'object' => $object,
			'ga4'    => isset( $event['ga4'] ) && is_string( $event['ga4'] ) ? $event['ga4'] : '',
		);
	}

	/**
	 * Add a report: `{ id, title, type: top|series|totals|attribution|funnel, event, events, email, limit, tier }`
	 * (`funnel` takes `email`, a declared email id, instead of an event).
	 *
	 * @param array $report Report.
	 * @return void
	 */
	protected function add_report( array $report ) {

		$id = isset( $report['id'] ) && is_string( $report['id'] ) ? $report['id'] : '';

		if ( ! preg_match( '/^[A-Za-z0-9_-]+$/', $id ) ) {
			$this->errors[] = 'reports: an item has no valid id';
			return;
		}

		$type = isset( $report['type'] ) ? (string) $report['type'] : '';

		if ( ! in_array( $type, self::REPORT_TYPES, true ) ) {
			$this->errors[] = sprintf( 'reports: "%s" has unknown type "%s"', $id, $type );
			return;
		}

		$out = array(
			'id'     => $id,
			'title'  => isset( $report['title'] ) ? (string) $report['title'] : $id,
			'type'   => $type,
			'event'  => isset( $report['event'] ) ? (string) $report['event'] : '',
			'events' => array(),
			'email'  => '',
			'limit'  => isset( $report['limit'] ) ? max( 1, min( 100, (int) $report['limit'] ) ) : 10,
			'tier'   => isset( $report['tier'] ) && 'pro' === $report['tier'] ? 'pro' : 'free',
		);

		// A WordPress.org build has no Pro reports at all (not even locked ones): Pro is a separate plugin.
		if ( 'pro' === $out['tier'] && $this->plugin->is_wporg() ) {
			return;
		}

		if ( 'funnel' === $type ) {
			$out['event'] = '';
			$out['email'] = isset( $report['email'] ) ? (string) $report['email'] : '';
			if ( ! isset( $this->emails[ $out['email'] ] ) ) {
				$this->errors[] = sprintf( 'reports: "%s" uses unknown email "%s"', $id, $out['email'] );
				return;
			}
		} elseif ( 'totals' === $type ) {
			$events = isset( $report['events'] ) ? array_values( array_map( 'strval', (array) $report['events'] ) ) : array_keys( $this->events );
			foreach ( $events as $event ) {
				if ( ! isset( $this->events[ $event ] ) ) {
					$this->errors[] = sprintf( 'reports: "%s" uses unknown event "%s"', $id, $event );
				}
			}
			$out['events'] = array_values( array_intersect( $events, array_keys( $this->events ) ) );
		} elseif ( ! isset( $this->events[ $out['event'] ] ) ) {
			$this->errors[] = sprintf( 'reports: "%s" uses unknown event "%s"', $id, $out['event'] );
			return;
		}

		$this->reports[ $id ] = $out;
	}

	/**
	 * Analytics options.
	 *
	 * @param array $analytics Declaration.
	 * @return array
	 */
	protected function normalize_analytics( array $analytics ) {
		return array(
			'retention_days'   => isset( $analytics['retention_days'] ) ? max( 1, min( 3650, (int) $analytics['retention_days'] ) ) : 180,
			'ga4'              => ! empty( $analytics['ga4'] ),
			'attribution_days' => isset( $analytics['attribution_days'] ) ? max( 1, min( 365, (int) $analytics['attribution_days'] ) ) : 30,
			'empty_text'       => isset( $analytics['empty_text'] ) ? (string) $analytics['empty_text'] : '',
		);
	}

	/**
	 * Add an email: `{ id, title, description, tier, recipient: customer|admin, subject, heading,
	 * template, template_plain, preview_args, enabled_default, tracking }` (`tracking`: open/click
	 * tracking, default false; see XTFW\Emails\Tracking).
	 *
	 * `kind`: 'marketing' (default: WooCommerce email, unsubscribe link) or 'service' (what somebody asked
	 * for or paid for: XTFW\Emails\Service). A service email also takes `attachments` and `on_result` callables,
	 * and is never tracked.
	 *
	 * @param array $email Email.
	 * @return void
	 */
	protected function add_email( array $email ) {

		$id = isset( $email['id'] ) && is_string( $email['id'] ) ? $email['id'] : '';

		if ( ! preg_match( '/^[a-z0-9_]{1,40}$/', $id ) ) {
			$this->errors[] = sprintf( 'emails: id "%s" must be 1-40 lowercase letters, digits or _', $id );
			return;
		}

		$out = array_merge(
			array(
				'title'           => $id,
				'description'     => '',
				'tier'            => 'free',
				'recipient'       => 'customer',
				'subject'         => '',
				'heading'         => '',
				'template'        => '',
				'template_plain'  => '',
				'preview_args'    => '',
				'enabled_default' => true,
				'tracking'        => false,
			),
			$email,
			array( 'id' => $id )
		);

		$out['tier'] = 'pro' === $out['tier'] ? 'pro' : 'free';

		// A WordPress.org build has no Pro emails (their templates ship only with Pro).
		if ( 'pro' === $out['tier'] && $this->plugin->is_wporg() ) {
			return;
		}

		$out['recipient']       = 'admin' === $out['recipient'] ? 'admin' : 'customer';
		$out['enabled_default'] = (bool) $out['enabled_default'];
		$out['tracking']        = (bool) $out['tracking'];

		if ( isset( $out['kind'] ) && 'service' === $out['kind'] ) {
			$out['tracking'] = false;
		} else {
			unset( $out['kind'] );
		}

		if ( '' === (string) $out['template'] || ! is_readable( (string) $out['template'] ) ) {
			$this->errors[] = sprintf( 'emails: "%s" template is missing', $id );
		}

		$this->emails[ $id ] = $out;
	}

	/**
	 * Product edit panel: `{ title, fields: [field definitions], insights: callable, actions: [{ id,
	 * label, description, tier, callback, confirm }], post_types: ['product'] }`. Fields are checked by
	 * XTFW\Admin\Product_Panel (they are not settings); here only the shape is.
	 *
	 * @param array $panel Declaration.
	 * @return array
	 */
	protected function normalize_product_panel( array $panel ) {

		$fields = array();

		foreach ( isset( $panel['fields'] ) && is_array( $panel['fields'] ) ? $panel['fields'] : array() as $field ) {
			if ( ! is_array( $field ) || empty( $field['id'] ) || ! is_string( $field['id'] ) || ! preg_match( '/^[a-z0-9_]{1,40}$/', $field['id'] ) || empty( $field['type'] ) ) {
				$this->errors[] = 'product_panel: a field needs an id (1-40 lowercase letters, digits or _) and a type';
				continue;
			}
			// No Pro fields in a WordPress.org build.
			if ( isset( $field['tier'] ) && 'pro' === $field['tier'] && $this->plugin->is_wporg() ) {
				continue;
			}
			// Where the field shows (3.0.0.36): 'post' (product tab / meta box), 'variation' (each
			// variation row), 'term' (every panel taxonomy) or a taxonomy slug. Default: post + term.
			$objects          = isset( $field['objects'] ) ? array_values( array_filter( preg_replace( '/[^a-z0-9_-]/', '', array_map( 'strtolower', array_map( 'strval', (array) $field['objects'] ) ) ) ) ) : array();
			$field['objects'] = $objects ? $objects : array( 'post', 'term' );
			$fields[]         = $field;
		}

		$actions = array();

		foreach ( isset( $panel['actions'] ) && is_array( $panel['actions'] ) ? $panel['actions'] : array() as $action ) {
			$id = is_array( $action ) && isset( $action['id'] ) && is_string( $action['id'] ) ? $action['id'] : '';
			if ( ! preg_match( '/^[a-z0-9_-]{1,40}$/', $id ) || isset( $actions[ $id ] ) || empty( $action['callback'] ) ) {
				$this->errors[] = sprintf( 'product_panel: action "%s" needs a unique id and a callback', $id );
				continue;
			}
			// No Pro actions in a WordPress.org build.
			if ( isset( $action['tier'] ) && 'pro' === $action['tier'] && $this->plugin->is_wporg() ) {
				continue;
			}
			$actions[ $id ] = array(
				'id'          => $id,
				'label'       => isset( $action['label'] ) ? (string) $action['label'] : $id,
				'description' => isset( $action['description'] ) ? (string) $action['description'] : '',
				'tier'        => isset( $action['tier'] ) && 'pro' === $action['tier'] ? 'pro' : 'free',
				'module'      => isset( $action['module'] ) ? (string) $action['module'] : '',
				'callback'    => $action['callback'],
				'confirm'     => isset( $action['confirm'] ) ? (string) $action['confirm'] : '',
			);
		}

		$types = isset( $panel['post_types'] ) ? array_values( array_filter( array_map( 'strval', (array) $panel['post_types'] ) ) ) : array( 'product' );
		// Term edit and add screens (3.0.0.36): term meta `_{prefix}_{field id}`.
		$taxonomies = isset( $panel['taxonomies'] ) ? array_values( array_filter( preg_replace( '/[^a-z0-9_-]/', '', array_map( 'strtolower', array_map( 'strval', (array) $panel['taxonomies'] ) ) ) ) ) : array();

		return array(
			'title'      => isset( $panel['title'] ) && '' !== (string) $panel['title'] ? (string) $panel['title'] : $this->plugin->name(),
			'fields'     => $fields,
			'insights'   => isset( $panel['insights'] ) ? $panel['insights'] : '',
			'actions'    => $actions,
			'post_types' => $types ? $types : array( 'product' ),
			'taxonomies' => $taxonomies,
			// Own storage (3.0.0.36): `load( $object_id, $type, $services )` → values by field id,
			// `save( $object_id, $values, $type, $services )`; otherwise one meta per field.
			'load'       => isset( $panel['load'] ) && is_callable( $panel['load'] ) ? $panel['load'] : null,
			'save'       => isset( $panel['save'] ) && is_callable( $panel['save'] ) ? $panel['save'] : null,
		);
	}

	/**
	 * List items of a top-level key.
	 *
	 * @param array  $schema Declaration.
	 * @param string $key    Key.
	 * @return array[]
	 */
	protected function items( array $schema, $key ) {

		if ( empty( $schema[ $key ] ) || ! is_array( $schema[ $key ] ) ) {
			return array();
		}

		return array_values( array_filter( $schema[ $key ], 'is_array' ) );
	}

	/**
	 * Storage declaration.
	 *
	 * @param array $schema Declaration.
	 * @return array
	 */
	protected function normalize_storage( array $schema ) {

		$storage = isset( $schema['storage'] ) ? $schema['storage'] : array();

		if ( is_string( $storage ) ) {
			$storage = array( 'type' => $storage );
		}

		$storage = array_merge(
			array(
				'type'   => 'native',
				'option' => '',
				'prefix' => '',
			),
			is_array( $storage ) ? $storage : array()
		);

		if ( ! in_array( $storage['type'], self::STORAGE_TYPES, true ) ) {
			$this->errors[]  = sprintf( 'storage: unknown type "%s", using native', $storage['type'] );
			$storage['type'] = 'native';
		}

		if ( 'native' === $storage['type'] ) {
			if ( '' === (string) $storage['option'] ) {
				$storage['option'] = ! empty( $schema['option'] ) ? (string) $schema['option'] : $this->plugin->prefix() . '_settings';
			}
		} elseif ( 'array' === $storage['type'] ) {
			if ( '' === (string) $storage['option'] ) {
				$storage['option'] = ! empty( $schema['option'] ) ? (string) $schema['option'] : $this->plugin->prefix();
			}
		} elseif ( '' === (string) $storage['prefix'] ) {
			$storage['prefix'] = $this->plugin->prefix() . '_';
		}

		return array(
			'type'   => (string) $storage['type'],
			'option' => (string) $storage['option'],
			'prefix' => (string) $storage['prefix'],
		);
	}

	/**
	 * Add a module.
	 *
	 * @param array $module Module.
	 * @return void
	 */
	protected function add_module( array $module ) {

		if ( empty( $module['id'] ) ) {
			$this->errors[] = 'modules: an item has no id';
			return;
		}

		$id = (string) $module['id'];

		$this->modules[ $id ] = array_merge(
			array(
				'title'       => $id,
				'description' => '',
				'tier'        => 'free',
				'default'     => false,
				'group'       => '',
				'cost'        => '',
				'section'     => '',
				'locked'      => false,
				'depends'     => array(),
				'preview_url' => '',
				'class'       => '',
			),
			$module,
			array( 'id' => $id )
		);

		$this->modules[ $id ]['tier']    = 'pro' === $this->modules[ $id ]['tier'] ? 'pro' : 'free';
		$this->modules[ $id ]['default'] = (bool) $this->modules[ $id ]['default'];
		$this->modules[ $id ]['locked']  = (bool) $this->modules[ $id ]['locked'];
		$this->modules[ $id ]['depends'] = array_values( array_map( 'strval', (array) $this->modules[ $id ]['depends'] ) );
	}

	/**
	 * Add a section.
	 *
	 * @param array $section Section.
	 * @return void
	 */
	protected function add_section( array $section ) {

		if ( empty( $section['id'] ) ) {
			$this->errors[] = 'sections: an item has no id';
			return;
		}

		$id = (string) $section['id'];

		if ( isset( $this->sections[ $id ] ) ) {
			$this->errors[] = sprintf( 'sections: duplicate id "%s"', $id );
			return;
		}

		$this->sections[ $id ] = array_merge(
			array(
				'title'       => $id,
				'description' => '',
				'group'       => '',
				'icon'        => '',
				'tier'        => 'free',
				'module'      => '',
				'visual'      => false,
				'part'        => '',
			),
			$section,
			array( 'id' => $id )
		);

		$this->sections[ $id ]['tier']   = 'pro' === $this->sections[ $id ]['tier'] ? 'pro' : 'free';
		$this->sections[ $id ]['visual'] = (bool) $this->sections[ $id ]['visual'];

		$groups = self::normalize_section_groups( isset( $section['groups'] ) ? $section['groups'] : array() );
		if ( $groups ) {
			$this->sections[ $id ]['groups'] = $groups;
		} else {
			unset( $this->sections[ $id ]['groups'] );
		}
	}

	/**
	 * A section's groups (the settings app shows one open at a time): a list of
	 * array( id, label, description ). `title` is accepted for `label`; items without an id, and
	 * repeated ids, are dropped.
	 *
	 * @param mixed $groups Declared groups.
	 * @return array[]
	 */
	public static function normalize_section_groups( $groups ) {

		$out  = array();
		$seen = array();

		foreach ( is_array( $groups ) ? $groups : array() as $key => $group ) {
			if ( is_string( $group ) ) {
				$group = array(
					'id'    => is_string( $key ) ? $key : trim( (string) preg_replace( '/[^a-z0-9_-]+/', '-', strtolower( $group ) ), '-' ),
					'label' => $group,
				);
			}
			if ( ! is_array( $group ) ) {
				continue;
			}
			$gid = isset( $group['id'] ) && is_scalar( $group['id'] ) ? (string) $group['id'] : ( is_string( $key ) ? $key : '' );
			if ( '' === $gid || isset( $seen[ $gid ] ) ) {
				continue;
			}
			$seen[ $gid ] = true;
			$label        = isset( $group['label'] ) ? $group['label'] : ( isset( $group['title'] ) ? $group['title'] : $gid );
			$item         = array(
				'id'    => $gid,
				'label' => (string) $label,
			);
			if ( isset( $group['description'] ) && is_string( $group['description'] ) && '' !== $group['description'] ) {
				$item['description'] = $group['description'];
			}
			$out[] = $item;
		}

		return $out;
	}

	/**
	 * Add a field.
	 *
	 * @param array $field Field.
	 * @return void
	 */
	protected function add_field( array $field ) {

		foreach ( array( 'id', 'type' ) as $key ) {
			if ( empty( $field[ $key ] ) || ! is_string( $field[ $key ] ) ) {
				$this->errors[] = sprintf( 'fields: an item has no %s%s', $key, isset( $field['id'] ) && is_string( $field['id'] ) ? ' ("' . $field['id'] . '")' : '' );
				return;
			}
		}

		$id = $field['id'];

		if ( isset( $this->fields[ $id ] ) ) {
			$this->errors[] = sprintf( 'fields: duplicate id "%s"', $id );
			return;
		}

		if ( ! preg_match( '/^[A-Za-z0-9_-]+$/', $id ) ) {
			$this->errors[] = sprintf( 'fields: id "%s" may only use letters, digits, _ and -', $id );
			return;
		}

		// Content-only fields (html, notice) may have no label.
		$required = isset( $field['type'] ) && in_array( $field['type'], array( 'html', 'notice', 'snippet' ), true ) ? array( 'section' ) : array( 'section', 'label' );
		foreach ( $required as $key ) {
			if ( ! isset( $field[ $key ] ) || '' === $field[ $key ] ) {
				$this->errors[] = sprintf( 'fields: "%s" has no %s', $id, $key );
			}
		}

		// An explicit `translatable` always wins; otherwise the type decides (text, textarea, html: yes).
		$explicit_translatable = array_key_exists( 'translatable', $field ) ? (bool) $field['translatable'] : null;

		$field = array_merge(
			array(
				'section'      => '',
				'label'        => $id,
				'help'         => '',
				'placeholder'  => '',
				'keywords'     => array(),
				'badge'        => '',
				'options'      => array(),
				'tier'         => 'free',
				'module'       => '',
				'show_if'      => array(),
				'advanced'     => false,
				'group'        => '',
				'essential'    => false,
				'responsive'   => false,
				'translatable' => false,
				'required'     => false,
				'multiple'     => false,
				'public'       => false,
				'css'          => array(),
				'preview'      => array(),
				'codec'        => '',
				'storage_keys' => array(),
			),
			$field
		);

		$field['tier']       = 'pro' === $field['tier'] ? 'pro' : 'free';
		$field['responsive'] = (bool) $field['responsive'];
		$field['advanced']   = (bool) $field['advanced'];
		$field['essential']  = (bool) $field['essential'];
		$field['group']      = is_scalar( $field['group'] ) ? (string) $field['group'] : '';
		$field['required']   = (bool) $field['required'];
		$field['keywords']   = array_values( array_map( 'strval', (array) $field['keywords'] ) );
		$field               = self::with_lazy_options( $field );
		$field['writable']   = $this->types->is_writable( $field['type'] );
		$field['known_type'] = $this->types->has( $field['type'] );

		if ( ! $field['known_type'] ) {
			$this->errors[] = sprintf( 'fields: "%s" has unknown type "%s" (read-only)', $id, $field['type'] );
		}

		if ( '' !== $field['codec'] && ! in_array( $field['codec'], self::CODECS, true ) ) {
			$this->errors[] = sprintf( 'fields: "%s" has unknown codec "%s"', $id, $field['codec'] );
			$field['codec'] = '';
		}

		// An ordered map (`ordered_map`: a pure reorder is a change). A keyed-map collection is stored as one.
		if ( ! empty( $field['ordered_map'] ) || 'keyed-map' === $field['codec'] ) {
			$field['ordered_map'] = true;
		}

		if ( 'keyed-map' === $field['codec'] ) {
			$field['key'] = Codecs::map_key( $field );
			$subs         = 'collection' === $field['type'] ? $this->types->sub_fields( $field ) : array();
			if ( ! in_array( $field['key'], array_column( $subs, 'id' ), true ) ) {
				$this->errors[] = sprintf( 'fields: "%s" (keyed-map) has no "%s" sub-field for the key', $id, $field['key'] );
			}
		}

		// A field inherits its section's tier and module.
		if ( isset( $this->sections[ $field['section'] ] ) ) {
			$section = $this->sections[ $field['section'] ];
			if ( 'pro' === $section['tier'] ) {
				$field['tier'] = 'pro';
			}
			if ( '' === $field['module'] && '' !== $section['module'] ) {
				$field['module'] = $section['module'];
			}
		}

		$field['css']    = $this->normalize_css( $field['css'], $id );
		$field           = $this->normalize_type_keys( $field );
		$field['secret'] = $this->types->is_secret( $field['type'] );
		$field           = $this->normalize_translatable( $field, $explicit_translatable );

		if ( $field['secret'] ) {
			$field = $this->normalize_secret( $field );
		}

		if ( ! is_array( $field['preview'] ) ) {
			$field['preview'] = array();
		}

		// Live preview: a field with a custom property previews instantly unless it says otherwise.
		if ( $field['css'] && empty( $field['preview']['mode'] ) ) {
			$field['preview']['mode'] = 'css';
		}
		if ( isset( $field['preview']['mode'] ) && 'css' === $field['preview']['mode'] && ! $field['css'] ) {
			$this->errors[] = sprintf( 'fields: "%s" previews as css but declares no css var', $id );
		}
		// Instant class swap on the part (`class` template, `{value}` for the chosen option; without it,
		// the class is on while the value is truthy), plus an optional data attribute set to the value.
		if ( isset( $field['preview']['mode'] ) && 'class' === $field['preview']['mode'] ) {
			$class = isset( $field['preview']['class'] ) && is_string( $field['preview']['class'] ) ? $field['preview']['class'] : '';
			if ( ! preg_match( '/^(?:[A-Za-z_]|\{value\})[A-Za-z0-9_{}-]*$/', $class ) || empty( $field['preview']['part'] ) ) {
				$this->errors[]           = sprintf( 'fields: "%s" previews as class but has no valid class template or part (using refresh)', $id );
				$field['preview']['mode'] = 'refresh';
				unset( $field['preview']['class'] );
			}
			if ( isset( $field['preview']['data'] ) && ! ( is_string( $field['preview']['data'] ) && preg_match( '/^data-[a-z0-9-]+$/', $field['preview']['data'] ) ) ) {
				unset( $field['preview']['data'] );
			}
			// `invert`: an on/off class that is on while the value is falsy (e.g. "hide when empty").
			$field['preview']['invert'] = ! empty( $field['preview']['invert'] );
		}
		// Motion settings: `replay` plays the part's open/close again after a change (true: the
		// field's state action; a string: the action; an array: `action` and/or `target`, the
		// element that moves).
		if ( isset( $field['preview']['replay'] ) ) {
			$field['preview']['replay'] = self::replay_spec( $field['preview']['replay'] );
			if ( null === $field['preview']['replay'] ) {
				$this->errors[] = sprintf( 'fields: "%s" has an invalid preview replay', $id );
				unset( $field['preview']['replay'] );
			}
		}

		if ( ! array_key_exists( 'default', $field ) ) {
			$field['default'] = $this->types->type_default( $field );
		}

		// A number may be left empty ("not set", saved as '') when it says so, or when it is empty by default.
		// Every other number needs a value: its plugin does not expect to read ''.
		if ( 'number' === $field['type'] ) {
			$field['allow_empty'] = ! $field['required'] && ( isset( $field['allow_empty'] ) ? (bool) $field['allow_empty'] : ( null === $field['default'] || '' === $field['default'] ) );
		}

		if ( $field['responsive'] ) {
			$field['default'] = Responsive::expand( $field['default'] );
		}

		// A keyed-map collection may declare its default as the stored map: the app edits rows.
		if ( 'collection' === $field['type'] && 'keyed-map' === $field['codec'] && is_array( $field['default'] ) ) {
			$field['default'] = Codecs::decode( 'keyed-map', $field['default'], $field );
		}

		// Default collection rows get the same stable ids a save gives them.
		if ( 'collection' === $field['type'] && '' === $field['codec'] && is_array( $field['default'] ) && $this->types->sub_fields( $field ) ) {
			$field['default'] = Field_Types::with_row_ids( $field['default'], $id );
		}

		$this->fields[ $id ] = $field;
	}

	/**
	 * Normalize options to a list of { value, label, tier }.
	 *
	 * Accepts `value => label`, `value => array( 'label' => …, 'tier' => 'pro' )` and lists of
	 * `array( 'value' => …, 'label' => … )`.
	 *
	 * @param mixed $options Options.
	 * @return array[]
	 */
	public static function normalize_options( $options ) {

		$out = array();

		foreach ( is_array( $options ) ? $options : array() as $key => $option ) {

			if ( is_array( $option ) && array_key_exists( 'value', $option ) ) {
				$value = $option['value'];
			} else {
				$value = $key;
			}

			if ( is_array( $option ) ) {
				$label = isset( $option['label'] ) ? $option['label'] : (string) $value;
				$tier  = isset( $option['tier'] ) && 'pro' === $option['tier'] ? 'pro' : 'free';
			} else {
				$label = (string) $option;
				$tier  = 'free';
			}

			$item = array(
				'value' => (string) $value,
				'label' => (string) $label,
				'tier'  => $tier,
			);

			// Icon options: inline SVG (sanitized when sent to the app), an icon font class (2.x icon
			// fonts; the plugin loads the font on its settings screen) and a group heading. Menus: a
			// one-line description and an app icon name (the rich menu).
			foreach ( array( 'svg', 'group', 'class', 'description', 'icon' ) as $key ) {
				if ( is_array( $option ) && isset( $option[ $key ] ) && is_string( $option[ $key ] ) && '' !== $option[ $key ] ) {
					$item[ $key ] = $option[ $key ];
				}
			}

			$out[] = $item;
		}

		return $out;
	}

	/**
	 * Is an `options` declaration a callable returning the options (resolved lazily): a function
	 * name or 'Class::method' string, a closure or invokable object, or array( class|object, method ).
	 * A plain list such as array( 'Small', 'Large' ) stays a list unless it names a real method.
	 *
	 * @param mixed $options Declared options.
	 * @return bool
	 */
	public static function is_lazy_options( $options ) {

		if ( is_string( $options ) ) {
			return '' !== trim( $options );
		}

		if ( is_object( $options ) ) {
			return is_callable( $options );
		}

		return is_array( $options ) && array( 0, 1 ) === array_keys( $options ) && is_string( $options[1] ) && ( is_object( $options[0] ) || is_string( $options[0] ) ) && is_callable( $options );
	}

	/**
	 * Normalize a field's `options`: a callable is kept in `options_callback` (never called here) and
	 * `options` stays empty until options_of() resolves it; anything else goes through normalize_options().
	 *
	 * @param array $field Field (or sub-field).
	 * @return array
	 */
	public static function with_lazy_options( array $field ) {

		$options = isset( $field['options'] ) ? $field['options'] : array();

		if ( self::is_lazy_options( $options ) ) {
			$field['options_callback'] = $options;
			$field['options']          = array();
			return $field;
		}

		unset( $field['options_callback'] );
		$field['options'] = self::normalize_options( $options );

		return $field;
	}

	/**
	 * Options of a normalized field as { value, label, tier } items. A lazy list (`options_callback`)
	 * is resolved on first use and remembered for the request; a callable that fails, throws or
	 * returns a non-array gives no options and is logged once.
	 *
	 * @param array $field   Normalized field (or sub-field).
	 * @param bool  $resolve Call the callable when it was not resolved yet in this request (false: no options until it is).
	 * @return array[]
	 */
	public static function options_of( array $field, $resolve = true ) {

		if ( ! isset( $field['options_callback'] ) ) {
			return isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
		}

		$callback = $field['options_callback'];
		$key      = self::callable_key( $callback );

		if ( array_key_exists( $key, self::$lazy_options ) ) {
			return self::$lazy_options[ $key ];
		}

		if ( ! $resolve ) {
			return array();
		}

		// Remembered before the call: a callable that reads its own field again gets no options instead of looping.
		self::$lazy_options[ $key ] = array();

		$result = null;
		$error  = '';

		if ( ! is_callable( $callback ) ) {
			$error = 'is not callable';
		} else {
			try {
				$result = call_user_func( $callback );
			} catch ( \Throwable $e ) {
				$error = 'threw ' . get_class( $e ) . ': ' . $e->getMessage();
			}
			if ( '' === $error && ! is_array( $result ) ) {
				$error = 'returned ' . gettype( $result ) . ', not an array';
			}
		}

		if ( '' !== $error ) {
			self::log_lazy_failure( $key, $error );
			return array();
		}

		self::$lazy_options[ $key ] = self::normalize_options( $result );

		return self::$lazy_options[ $key ];
	}

	/**
	 * Forget the lazy option lists resolved so far (tests, or after changing what they read).
	 *
	 * @return void
	 */
	public static function reset_lazy_options() {
		self::$lazy_options = array();
		self::$lazy_failed  = array();
	}

	/**
	 * Memo key of a callable.
	 *
	 * @param mixed $callback Callable.
	 * @return string
	 */
	protected static function callable_key( $callback ) {

		if ( is_string( $callback ) ) {
			return ltrim( $callback, '\\' );
		}

		if ( is_object( $callback ) ) {
			return spl_object_hash( $callback );
		}

		if ( is_array( $callback ) && isset( $callback[0], $callback[1] ) ) {
			$owner = is_object( $callback[0] ) ? get_class( $callback[0] ) . '#' . spl_object_hash( $callback[0] ) : ltrim( (string) $callback[0], '\\' );
			return $owner . '::' . (string) $callback[1];
		}

		return md5( serialize( $callback ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Memo key only.
	}

	/**
	 * Report a failing options callable once per request: action `xtfw_options_callback_failed( $key, $error )`
	 * and, with WP_DEBUG, the PHP error log.
	 *
	 * @param string $key   Callable key.
	 * @param string $error What went wrong.
	 * @return void
	 */
	protected static function log_lazy_failure( $key, $error ) {

		if ( isset( self::$lazy_failed[ $key ] ) ) {
			return;
		}

		self::$lazy_failed[ $key ] = true;

		if ( function_exists( 'do_action' ) ) {
			/**
			 * A field's `options` callable failed; the field has no options in this request.
			 *
			 * @param string $key   Callable ('function', 'Class::method' or an object hash).
			 * @param string $error What went wrong.
			 */
			do_action( 'xtfw_options_callback_failed', $key, $error );
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug-only notice for developers.
			error_log( sprintf( 'XT Framework: the options callable %s %s; the field has no options.', $key, $error ) );
		}
	}

	/**
	 * Row `layout` (wide or row), and keys of particular field types: html/notice `content` (wp_kses_post) and notice `level`,
	 * media `accept` (mime types), product/term `multiple`, term `taxonomy`, icon `allow_custom`.
	 *
	 * @param array $field Field.
	 * @return array
	 */
	protected function normalize_type_keys( array $field ) {

		// Row layout (any type): `wide` puts the control under the label at full width, `row` keeps
		// label and control side by side; unset leaves it to the type (registerFieldType's `layout`).
		if ( isset( $field['layout'] ) ) {
			$layout = is_string( $field['layout'] ) ? strtolower( trim( $field['layout'] ) ) : '';
			if ( in_array( $layout, array( 'wide', 'row' ), true ) ) {
				$field['layout'] = $layout;
			} else {
				$this->errors[] = sprintf( 'fields: "%s" has unknown layout (use "wide" or "row")', $field['id'] );
				unset( $field['layout'] );
			}
		}

		switch ( $field['type'] ) {

			case 'html':
			case 'notice':
				$field['content'] = isset( $field['content'] ) && is_scalar( $field['content'] ) ? wp_kses_post( (string) $field['content'] ) : '';
				if ( 'notice' === $field['type'] ) {
					$level          = isset( $field['level'] ) ? (string) $field['level'] : '';
					$field['level'] = in_array( $level, array( 'info', 'warning', 'success', 'error' ), true ) ? $level : 'info';
				}
				break;

			case 'snippet':
				// `code`: the text to copy (shown as is); `docs`: { url, label } opens the docs.
				$field['code'] = isset( $field['code'] ) && is_scalar( $field['code'] ) ? (string) $field['code'] : '';
				if ( '' === $field['code'] ) {
					$this->errors[] = sprintf( 'fields: snippet "%s" needs a `code`', $field['id'] );
				}
				$docs          = isset( $field['docs'] ) && is_array( $field['docs'] ) ? $field['docs'] : array();
				$field['docs'] = ! empty( $docs['url'] ) ? array(
					'url'   => esc_url_raw( (string) $docs['url'] ),
					'label' => ! empty( $docs['label'] ) ? (string) $docs['label'] : __( 'Documentation', 'xt-framework' ),
				) : null;
				break;

			case 'media':
				$accept = array();
				foreach ( isset( $field['accept'] ) ? (array) $field['accept'] : array() as $mime ) {
					if ( is_string( $mime ) && preg_match( '#^[a-z0-9.+-]+/[a-z0-9.+-]+$#', strtolower( trim( $mime ) ) ) ) {
						$accept[] = strtolower( trim( $mime ) );
					}
				}
				$field['accept']   = array_values( array_unique( $accept ) );
				$field['multiple'] = false;
				break;

			case 'sortable':
				// `ordered => false`: a set of choices (pages, menus), drawn as chips to pick, not a list to order.
				$field['ordered'] = ! isset( $field['ordered'] ) || (bool) $field['ordered'];
				break;

			case 'product':
			case 'term':
				$field['multiple'] = (bool) $field['multiple'];
				if ( 'term' === $field['type'] ) {
					$taxonomy = isset( $field['taxonomy'] ) && is_string( $field['taxonomy'] ) ? preg_replace( '/[^a-z0-9_-]/', '', strtolower( $field['taxonomy'] ) ) : '';
					if ( '' === $taxonomy ) {
						$this->errors[] = sprintf( 'fields: "%s" has no taxonomy (using "category")', $field['id'] );
						$taxonomy       = 'category';
					}
					$field['taxonomy'] = $taxonomy;
				}
				break;

			case 'icon':
				$field['allow_custom'] = ! empty( $field['allow_custom'] );
				break;
		}

		return $field;
	}

	/**
	 * Resolve `translatable` (WPML / Polylang string translation, XTFW\I18n\Translator): the field's own
	 * key when it has one, else the type's default (text, textarea and html on; colours, numbers, choices,
	 * ids, URLs, code and secrets off). Collection sub-fields resolve the same way; a collection declared
	 * `translatable => false` turns every sub-field off, and a collection is translatable when a sub-field is.
	 *
	 * @param array     $field    Field.
	 * @param bool|null $explicit The declared flag, or null.
	 * @return array
	 */
	protected function normalize_translatable( array $field, $explicit ) {

		if ( 'collection' === $field['type'] && isset( $field['fields'] ) && is_array( $field['fields'] ) ) {
			foreach ( $field['fields'] as $key => $sub ) {
				if ( ! is_array( $sub ) ) {
					continue;
				}
				if ( false === $explicit ) {
					$sub['translatable'] = false;
				} elseif ( array_key_exists( 'translatable', $sub ) ) {
					$sub['translatable'] = (bool) $sub['translatable'];
				} else {
					$sub['translatable'] = $this->types->translatable_default( array_merge( array( 'type' => 'text' ), $sub ) );
				}
				$field['fields'][ $key ] = $sub;
			}
		}

		$field['translatable'] = null === $explicit ? $this->types->translatable_default( $field ) : $explicit;

		if ( 'collection' === $field['type'] && $field['translatable'] && ! $this->types->translatable_default( $field ) ) {
			// Declared translatable, but no sub-field is: nothing to translate.
			$field['translatable'] = false;
		}

		return $field;
	}

	/**
	 * Translation options (`i18n`).
	 *
	 * @return array{mode:string}
	 */
	public function i18n() {
		return $this->i18n;
	}

	/**
	 * Personal data declarations (`privacy`): `{ policy, data: { id: declaration } }`.
	 *
	 * @return array{policy:mixed,data:array}
	 */
	public function privacy() {
		return $this->privacy;
	}

	/**
	 * Translatable writable fields (not secrets), in declaration order.
	 *
	 * @return array<string,array>
	 */
	public function translatable_fields() {
		return array_filter(
			$this->writable_fields(),
			function ( $field ) {
				return ! empty( $field['translatable'] );
			}
		);
	}

	/**
	 * A secret field (write-only, Secrets): no default, no device values, no CSS or preview, and an
	 * optional wp-config.php `constant` that overrides the stored value.
	 *
	 * @param array $field Field.
	 * @return array
	 */
	protected function normalize_secret( array $field ) {

		if ( array_key_exists( 'default', $field ) && '' !== $field['default'] && null !== $field['default'] ) {
			$this->errors[] = sprintf( 'fields: "%s" is a secret and cannot have a default (ignored)', $field['id'] );
		}

		foreach ( array( 'responsive', 'css', 'preview' ) as $key ) {
			if ( ! empty( $field[ $key ] ) ) {
				$this->errors[] = sprintf( 'fields: "%s" is a secret and cannot use %s (ignored)', $field['id'], $key );
			}
		}

		$constant = isset( $field['constant'] ) && is_string( $field['constant'] ) ? trim( $field['constant'] ) : '';

		if ( '' !== $constant && ! preg_match( '/^[A-Z_][A-Z0-9_]*$/', $constant ) ) {
			$this->errors[] = sprintf( 'fields: "%s" constant must be an upper-case PHP constant name (ignored)', $field['id'] );
			$constant       = '';
		}

		$field['default']      = '';
		$field['responsive']   = false;
		$field['multiple']     = false;
		$field['translatable'] = false;
		$field['css']          = array();
		$field['preview']      = array();
		$field['constant']     = $constant;

		return $field;
	}

	/**
	 * Options as the app gets them: inline SVGs sanitized (dropped when nothing is left).
	 *
	 * @param array $options Normalized options.
	 * @return array
	 */
	protected static function options_to_rest( array $options ) {

		foreach ( $options as $index => $option ) {
			if ( isset( $option['svg'] ) ) {
				$svg = Svg::sanitize( $option['svg'] );
				if ( '' === $svg ) {
					unset( $options[ $index ]['svg'] );
				} else {
					$options[ $index ]['svg'] = $svg;
				}
			}
		}

		return $options;
	}

	/**
	 * Menu details by option value: `option_descriptions` (a one-line description) and
	 * `option_icons` (an app icon name), maps of value => text. An option's own keys win.
	 *
	 * @param array $options Normalized options.
	 * @param array $field   Field.
	 * @return array
	 */
	public static function with_option_details( array $options, array $field ) {

		$maps = array(
			'description' => isset( $field['option_descriptions'] ) && is_array( $field['option_descriptions'] ) ? $field['option_descriptions'] : array(),
			'icon'        => isset( $field['option_icons'] ) && is_array( $field['option_icons'] ) ? $field['option_icons'] : array(),
		);

		foreach ( $options as $index => $option ) {
			foreach ( $maps as $key => $map ) {
				$value = (string) $option['value'];
				if ( ! isset( $option[ $key ] ) && isset( $map[ $value ] ) && is_string( $map[ $value ] ) && '' !== $map[ $value ] ) {
					$options[ $index ][ $key ] = $map[ $value ];
				}
			}
		}

		return $options;
	}

	/**
	 * REST base of a taxonomy (its name when it has none or is not registered yet).
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return string
	 */
	protected static function taxonomy_rest_base( $taxonomy ) {

		$object = function_exists( 'get_taxonomy' ) ? get_taxonomy( $taxonomy ) : false;

		return is_object( $object ) && ! empty( $object->rest_base ) && is_string( $object->rest_base ) ? $object->rest_base : $taxonomy;
	}

	/**
	 * CSS output declaration.
	 *
	 * `customizer => true` (storage-compatible Customizer plugins): the framework rewrites the field's
	 * 2.x Customizer `output` rules to read the property (Customizer_Vars), and the name defaults to
	 * `--{option base}-{id}` with dashes (`--xt-wooqv-trigger-bg-color`). `part`: the preview part that re-renders when those rules appear
	 * or go (the value turns empty or set). `settle`: also re-render `part` after every change, for
	 * outputs the property cannot carry (a body class, a computed gradient).
	 *
	 * @param mixed  $css `{ var, selector?, unit?, pattern?, customizer?, part?, settle? }` or a variable name.
	 * @param string $id  Field id.
	 * @return array
	 */
	protected function normalize_css( $css, $id = '' ) {

		if ( is_string( $css ) ) {
			$css = array( 'var' => $css );
		}

		if ( is_array( $css ) && empty( $css['var'] ) && ! empty( $css['customizer'] ) && '' !== (string) $id ) {
			$css['var'] = '--' . str_replace( '_', '-', $this->option_base() . '-' . $id );
		}

		if ( ! is_array( $css ) || empty( $css['var'] ) ) {
			return array();
		}

		$var = (string) $css['var'];

		if ( 0 !== strpos( $var, '--' ) ) {
			$var = '--' . $var;
		}

		if ( ! preg_match( '/^--[A-Za-z0-9_-]+$/', $var ) ) {
			$this->errors[] = sprintf( 'css: invalid variable name "%s"', $var );
			return array();
		}

		// `pattern`: the value inside a template, `$` standing for it (`$px`, `calc($ * 0.8)`), as the
		// 2.x Customizer's `value_pattern`. Same whitelist as values (Css::format()).
		$pattern = isset( $css['pattern'] ) ? (string) $css['pattern'] : '';
		if ( '' !== $pattern && ( false === strpos( $pattern, '$' ) || ! preg_match( '/^[A-Za-z0-9#%.,()\s+\-_*\/$]+$/', $pattern ) ) ) {
			$this->errors[] = sprintf( 'css: invalid pattern "%s" for "%s"', $pattern, $var );
			$pattern        = '';
		}

		$out = array(
			'var'      => $var,
			'selector' => ! empty( $css['selector'] ) ? (string) $css['selector'] : ':root',
			'unit'     => isset( $css['unit'] ) ? (string) $css['unit'] : '',
			'pattern'  => $pattern,
		);

		foreach ( array( 'customizer', 'settle' ) as $flag ) {
			if ( ! empty( $css[ $flag ] ) ) {
				$out[ $flag ] = true;
			}
		}
		if ( ! empty( $css['part'] ) ) {
			$out['part'] = (string) $css['part'];
		}
		if ( ! empty( $out['settle'] ) && empty( $out['part'] ) ) {
			$this->errors[] = sprintf( 'css: "%s" settles but names no part', $var );
			unset( $out['settle'] );
		}

		return $out;
	}

	/**
	 * Check section, module and show_if references.
	 *
	 * @return void
	 */
	protected function check_references() {

		foreach ( $this->sections as $section ) {
			if ( '' !== $section['group'] && $this->groups && ! isset( $this->groups[ $section['group'] ] ) ) {
				$this->errors[] = sprintf( 'sections: "%s" uses unknown group "%s"', $section['id'], $section['group'] );
			}
			if ( '' !== $section['module'] && ! isset( $this->modules[ $section['module'] ] ) ) {
				$this->errors[] = sprintf( 'sections: "%s" uses unknown module "%s"', $section['id'], $section['module'] );
			}
		}

		foreach ( $this->fields as $field ) {
			if ( '' !== $field['section'] && ! isset( $this->sections[ $field['section'] ] ) ) {
				$this->errors[] = sprintf( 'fields: "%s" uses unknown section "%s"', $field['id'], $field['section'] );
			}
			if ( '' !== $field['module'] && ! isset( $this->modules[ $field['module'] ] ) ) {
				$this->errors[] = sprintf( 'fields: "%s" uses unknown module "%s"', $field['id'], $field['module'] );
			}
			foreach ( self::condition_fields( $field['show_if'] ) as $ref ) {
				if ( ! isset( $this->fields[ $ref ] ) ) {
					$this->errors[] = sprintf( 'fields: "%s" show_if uses unknown field "%s"', $field['id'], $ref );
				}
			}
		}
	}

	/**
	 * Field ids a condition reads.
	 *
	 * @param mixed $condition show_if.
	 * @return string[]
	 */
	public static function condition_fields( $condition ) {

		if ( ! is_array( $condition ) || array() === $condition ) {
			return array();
		}

		if ( isset( $condition[0], $condition[1] ) && is_string( $condition[0] ) && is_string( $condition[1] ) ) {
			return array( $condition[0] );
		}

		$children = isset( $condition['all'] ) ? $condition['all'] : ( isset( $condition['any'] ) ? $condition['any'] : $condition );
		$out      = array();

		foreach ( (array) $children as $child ) {
			$out = array_merge( $out, self::condition_fields( $child ) );
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Preview declaration.
	 *
	 * @param array $preview Preview.
	 * @return array
	 */
	protected function normalize_preview( array $preview ) {

		$out = array(
			'url'    => isset( $preview['url'] ) ? (string) $preview['url'] : 'shop',
			'parts'  => array(),
			'states' => array(),
		);

		// `ajax`: front-end AJAX actions (admin-ajax `action` or `wc-ajax` endpoint) whose requests may carry the
		// preview token, so content a plugin loads after the page (a modal's body) shows the unsaved values too.
		$out['ajax'] = array();
		foreach ( isset( $preview['ajax'] ) ? (array) $preview['ajax'] : array() as $action ) {
			if ( is_string( $action ) && preg_match( '/^[A-Za-z0-9_-]{1,80}$/', $action ) ) {
				$out['ajax'][] = $action;
			}
		}

		// `product`: callable returning the product id (or WC_Product) the `product` reference opens; called by XTFW\Preview\Url_Resolver only.
		if ( isset( $preview['product'] ) && ( is_string( $preview['product'] ) || is_array( $preview['product'] ) || is_object( $preview['product'] ) ) ) {
			$out['product'] = $preview['product'];
		}

		foreach ( isset( $preview['parts'] ) ? (array) $preview['parts'] : array() as $part ) {
			if ( is_array( $part ) && ! empty( $part['id'] ) ) {
				$out['parts'][] = array_merge(
					array(
						'title'    => (string) $part['id'],
						'selector' => '',
						'section'  => '',
					),
					$part
				);
			}
		}

		foreach ( isset( $preview['states'] ) ? (array) $preview['states'] : array() as $state ) {
			if ( is_array( $state ) && ! empty( $state['id'] ) ) {
				$out['states'][] = array_merge(
					array(
						'title'  => (string) $state['id'],
						'url'    => $out['url'],
						'action' => '',
					),
					$state
				);
			}
		}

		return $out;
	}

	/**
	 * Live preview defaults: a field on a visual section that declares neither a custom property nor
	 * a preview mode refreshes its part (the field's, else the section's) when that part can be
	 * re-rendered, and reloads otherwise. Structural settings so never leave the preview stale.
	 *
	 * @return void
	 */
	protected function preview_defaults() {

		$parts = array();
		foreach ( $this->preview['parts'] as $part ) {
			if ( '' !== (string) $part['selector'] || ! empty( $part['refresh'] ) ) {
				$parts[ $part['id'] ] = true;
			}
		}

		foreach ( $this->fields as $id => $field ) {

			if ( ! $field['writable'] || $field['css'] || ! empty( $field['preview']['mode'] ) ) {
				continue;
			}

			$section = isset( $this->sections[ $field['section'] ] ) ? $this->sections[ $field['section'] ] : null;

			if ( ! $section || ! $section['visual'] ) {
				continue;
			}

			$part = ! empty( $field['preview']['part'] ) ? (string) $field['preview']['part'] : (string) $section['part'];

			if ( '' !== $part && isset( $parts[ $part ] ) ) {
				$this->fields[ $id ]['preview']['mode'] = 'refresh';
				$this->fields[ $id ]['preview']['part'] = $part;
			} else {
				$this->fields[ $id ]['preview']['mode'] = 'reload';
			}
		}
	}

	/**
	 * Wizard declaration.
	 *
	 * @param array $wizard Wizard.
	 * @return array
	 */
	protected function normalize_wizard( array $wizard ) {

		$steps = array();

		foreach ( isset( $wizard['steps'] ) ? (array) $wizard['steps'] : array() as $step ) {

			if ( ! is_array( $step ) || empty( $step['id'] ) ) {
				continue;
			}

			$fields = array();
			foreach ( isset( $step['fields'] ) ? (array) $step['fields'] : array() as $id ) {
				if ( isset( $this->fields[ $id ] ) ) {
					$fields[] = (string) $id;
				} else {
					$this->errors[] = sprintf( 'wizard: step "%s" uses unknown field "%s"', $step['id'], $id );
				}
			}

			$steps[] = array_merge(
				array(
					'title'       => (string) $step['id'],
					'description' => '',
				),
				$step,
				array( 'fields' => $fields )
			);
		}

		return array_merge( $wizard, array( 'steps' => $steps ) );
	}

	/**
	 * Add a "Get started" checklist item: `{ id, title, description?, done_if, action? }`.
	 *
	 * `done_if`: `{ field, op?, value? }` (show_if semantics; op defaults to `=` with a value, else
	 * `truthy`), a show_if condition (`[field, op, value]`, `{ all }`, `{ any }`), or
	 * `{ callback: callable }` called with the plugin's XTFW\Core\Services. `action`: `{ route }`
	 * (admin app route), `{ url }` (absolute or admin-relative) or `{ field }`. Invalid items are dropped.
	 *
	 * @param array $item Item.
	 * @return void
	 */
	protected function add_checklist_item( array $item ) {

		$id = isset( $item['id'] ) && is_string( $item['id'] ) ? $item['id'] : '';

		if ( ! preg_match( '/^[a-z0-9_-]{1,64}$/', $id ) || isset( $this->checklist[ $id ] ) ) {
			$this->errors[] = sprintf( 'checklist: id "%s" must be unique, lowercase letters, digits, _ or -', $id );
			return;
		}

		$title = isset( $item['title'] ) ? sanitize_text_field( (string) $item['title'] ) : '';

		if ( '' === $title ) {
			$this->errors[] = sprintf( 'checklist: "%s" has no title', $id );
			return;
		}

		$done_if = $this->normalize_done_if( isset( $item['done_if'] ) ? $item['done_if'] : null );

		if ( null === $done_if ) {
			$this->errors[] = sprintf( 'checklist: "%s" needs done_if { field, op, value } on a known field or { callback }', $id );
			return;
		}

		$this->checklist[ $id ] = array(
			'id'          => $id,
			'title'       => $title,
			'description' => isset( $item['description'] ) ? sanitize_text_field( (string) $item['description'] ) : '',
			'done_if'     => $done_if,
			'action'      => $this->normalize_checklist_action( $id, isset( $item['action'] ) ? $item['action'] : null ),
		);
	}

	/**
	 * Checklist `done_if` → `{ condition }` or `{ callback }`, null when invalid.
	 *
	 * @param mixed $done_if Declaration.
	 * @return array|null
	 */
	protected function normalize_done_if( $done_if ) {

		if ( ! is_array( $done_if ) || array() === $done_if ) {
			return null;
		}

		if ( array_key_exists( 'callback', $done_if ) ) {
			$callback = $done_if['callback'];
			$valid    = ( is_string( $callback ) && preg_match( '/^[A-Za-z_\\\\][A-Za-z0-9_\\\\]*(::[A-Za-z_][A-Za-z0-9_]*)?$/', $callback ) )
				|| ( is_array( $callback ) && 2 === count( $callback ) && isset( $callback[0], $callback[1] ) && is_string( $callback[1] ) )
				|| $callback instanceof \Closure;
			return $valid ? array( 'callback' => $callback ) : null;
		}

		$condition = self::checklist_condition( $done_if );

		if ( null === $condition ) {
			return null;
		}

		$fields = self::condition_fields( $condition );

		if ( ! $fields || array_diff( $fields, array_keys( $this->fields ) ) ) {
			return null;
		}

		return array( 'condition' => $condition );
	}

	/**
	 * A checklist condition in show_if form. Accepts `{ field, op?, value? }`, show_if tuples
	 * `[ field, op, value ]`, and `{ all: [ … ] }` / `{ any: [ … ] }` trees whose entries use either form.
	 *
	 * @param mixed $node Condition.
	 * @return array|null
	 */
	protected static function checklist_condition( $node ) {

		if ( ! is_array( $node ) || array() === $node ) {
			return null;
		}

		foreach ( array( 'all', 'any' ) as $group ) {
			if ( isset( $node[ $group ] ) && is_array( $node[ $group ] ) ) {
				$items = array();
				foreach ( $node[ $group ] as $child ) {
					$child = self::checklist_condition( $child );
					if ( null === $child ) {
						return null;
					}
					$items[] = $child;
				}
				return $items ? array( $group => $items ) : null;
			}
		}

		if ( isset( $node['field'] ) ) {
			$op        = isset( $node['op'] ) ? (string) $node['op'] : ( array_key_exists( 'value', $node ) ? '=' : 'truthy' );
			$condition = array( (string) $node['field'], $op );
			if ( array_key_exists( 'value', $node ) ) {
				$condition[] = $node['value'];
			}
		} elseif ( isset( $node[0], $node[1] ) && is_string( $node[0] ) ) {
			$condition = array_values( $node );
			$op        = (string) $condition[1];
		} else {
			return null;
		}

		return in_array( $op, array( '=', '==', '!=', 'in', 'not_in', 'truthy', 'falsy' ), true ) ? $condition : null;
	}

	/**
	 * Checklist action → `{ route }`, `{ url }` or `{ field, section }`; null when none or invalid.
	 *
	 * @param string $id     Item id.
	 * @param mixed  $action Declaration.
	 * @return array|null
	 */
	protected function normalize_checklist_action( $id, $action ) {

		if ( ! is_array( $action ) || array() === $action ) {
			return null;
		}

		if ( isset( $action['field'] ) && is_string( $action['field'] ) && isset( $this->fields[ $action['field'] ] ) ) {
			return array(
				'field'   => $action['field'],
				'section' => (string) $this->fields[ $action['field'] ]['section'],
			);
		}

		if ( isset( $action['route'] ) && is_string( $action['route'] ) ) {
			$route = preg_replace( '#[^A-Za-z0-9_\-/?=&.]#', '', ltrim( $action['route'], '#/' ) );
			if ( '' !== $route ) {
				return array( 'route' => $route );
			}
		}

		if ( isset( $action['url'] ) && is_string( $action['url'] ) ) {
			$url = esc_url_raw( $action['url'] );
			if ( '' !== $url ) {
				return array( 'url' => $url );
			}
		}

		$this->errors[] = sprintf( 'checklist: "%s" action must be { route }, { url } or { field } on a known field', $id );

		return null;
	}

	// ----- Accessors. -----

	/**
	 * Plugin.
	 *
	 * @return Plugin_Context
	 */
	public function plugin() {
		return $this->plugin;
	}

	/**
	 * Field types.
	 *
	 * @return Field_Types
	 */
	public function types() {
		return $this->types;
	}

	/**
	 * Schema version.
	 *
	 * @return int
	 */
	public function version() {
		return $this->version;
	}

	/**
	 * Storage.
	 *
	 * @return array{type:string,option:string,prefix:string}
	 */
	public function storage() {
		return $this->storage;
	}

	/**
	 * Base name for the framework's own options (history, meta): the option, or the per-field prefix without its trailing underscore.
	 *
	 * @return string
	 */
	public function option_base() {
		return 'per-field' === $this->storage['type'] ? rtrim( $this->storage['prefix'], '_' ) : $this->storage['option'];
	}

	/**
	 * Option holding the modules map.
	 *
	 * @return string `{option}_modules` (native) or `{prefix}_modules`.
	 */
	public function modules_option() {
		return 'native' === $this->storage['type'] ? $this->storage['option'] . '_modules' : $this->plugin->prefix() . '_modules';
	}

	/**
	 * Declaration problems.
	 *
	 * @return string[]
	 */
	public function errors() {
		return $this->errors;
	}

	/**
	 * All fields.
	 *
	 * @return array<string,array>
	 */
	public function fields() {
		return $this->fields;
	}

	/**
	 * One field.
	 *
	 * @param string $id Field id.
	 * @return array|null
	 */
	public function field( $id ) {
		return isset( $this->fields[ $id ] ) ? $this->fields[ $id ] : null;
	}

	/**
	 * Is the field declared.
	 *
	 * @param string $id Field id.
	 * @return bool
	 */
	public function has_field( $id ) {
		return isset( $this->fields[ $id ] );
	}

	/**
	 * Writable fields stored with the settings (known types with a value). Secret fields are left
	 * out: they are stored apart (Secrets), so defaults, values, export, history and restore never see them.
	 *
	 * @return array<string,array>
	 */
	public function writable_fields() {
		return array_filter(
			$this->fields,
			function ( $field ) {
				return $field['writable'] && empty( $field['secret'] );
			}
		);
	}

	/**
	 * Secret fields (type `secret`).
	 *
	 * @return array<string,array>
	 */
	public function secret_fields() {
		return array_filter(
			$this->fields,
			function ( $field ) {
				return ! empty( $field['secret'] ) && $field['writable'];
			}
		);
	}

	/**
	 * Is the field a secret.
	 *
	 * @param string $id Field id.
	 * @return bool
	 */
	public function is_secret( $id ) {
		return ! empty( $this->fields[ $id ]['secret'] );
	}

	/**
	 * Admin app options.
	 *
	 * @return array{home:string}
	 */
	public function admin() {
		return $this->admin;
	}

	/**
	 * Does a value select an option marked `tier => 'pro'` (any device of a responsive value, any
	 * item of a multiple select).
	 *
	 * @param array $field   Normalized field.
	 * @param mixed $value   Value.
	 * @param bool  $resolve Resolve lazy options not resolved yet in this request (see options_of()).
	 * @return bool
	 */
	public static function uses_pro_option( array $field, $value, $resolve = true ) {

		$options = self::options_of( $field, $resolve );

		if ( ! $options ) {
			return false;
		}

		$pro = array();
		foreach ( $options as $option ) {
			if ( 'pro' === $option['tier'] ) {
				$pro[ (string) $option['value'] ] = true;
			}
		}

		if ( ! $pro ) {
			return false;
		}

		$items = ! empty( $field['responsive'] ) && Responsive::is_map( $value ) ? array_values( $value ) : array( $value );

		foreach ( $items as $item ) {
			foreach ( is_array( $item ) ? $item : array( $item ) as $one ) {
				if ( is_scalar( $one ) && isset( $pro[ (string) $one ] ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Is the field responsive.
	 *
	 * @param string $id Field id.
	 * @return bool
	 */
	public function is_responsive( $id ) {
		return isset( $this->fields[ $id ] ) && $this->fields[ $id ]['responsive'];
	}

	/**
	 * Defaults of the writable fields.
	 *
	 * @return array<string,mixed>
	 */
	public function defaults() {

		$out = array();

		foreach ( $this->writable_fields() as $id => $field ) {
			$out[ $id ] = $field['default'];
		}

		return $out;
	}

	/**
	 * Default of one field.
	 *
	 * @param string $id Field id.
	 * @return mixed
	 */
	public function default_value( $id ) {
		return isset( $this->fields[ $id ] ) ? $this->fields[ $id ]['default'] : null;
	}

	/**
	 * Groups.
	 *
	 * @return array<string,array>
	 */
	public function groups() {
		return $this->groups;
	}

	/**
	 * Sections.
	 *
	 * @return array<string,array>
	 */
	public function sections() {
		return $this->sections;
	}

	/**
	 * One section.
	 *
	 * @param string $id Section id.
	 * @return array|null
	 */
	public function section( $id ) {
		return isset( $this->sections[ $id ] ) ? $this->sections[ $id ] : null;
	}

	/**
	 * Field ids of a section.
	 *
	 * @param string $section Section id.
	 * @return string[]
	 */
	public function section_field_ids( $section ) {

		$out = array();

		foreach ( $this->fields as $id => $field ) {
			if ( $field['section'] === $section ) {
				$out[] = $id;
			}
		}

		return $out;
	}

	/**
	 * Modules.
	 *
	 * @return array<string,array>
	 */
	public function modules() {
		return $this->modules;
	}

	/**
	 * One module.
	 *
	 * @param string $id Module id.
	 * @return array|null
	 */
	public function module( $id ) {
		return isset( $this->modules[ $id ] ) ? $this->modules[ $id ] : null;
	}

	/**
	 * Preview declaration.
	 *
	 * @return array
	 */
	public function preview() {
		return $this->preview;
	}

	/**
	 * Wizard declaration.
	 *
	 * @return array
	 */
	public function wizard() {
		return $this->wizard;
	}

	/**
	 * Normalized checklist items by id (done_if callbacks included: never send these as they are).
	 *
	 * @return array<string,array>
	 */
	public function checklist() {
		return $this->checklist;
	}

	/**
	 * Set the checklist state resolver used by to_rest() when the context has none.
	 *
	 * @param callable|null $resolver fn( array $items ) → `{ done: { id: bool }, dismissed: bool }`.
	 * @return void
	 */
	public function set_checklist_state( $resolver ) {
		$this->checklist_state = is_callable( $resolver ) ? $resolver : null;
	}

	/**
	 * Fields with CSS output.
	 *
	 * @return array<string,array>
	 */
	public function css_fields() {
		return array_filter(
			$this->fields,
			function ( $field ) {
				return ! empty( $field['css'] ) && $field['writable'];
			}
		);
	}

	/**
	 * Every preview URL reference used by the declaration (main url, states, modules).
	 *
	 * @return string[]
	 */
	public function preview_refs() {

		$refs = array( $this->preview['url'] );

		foreach ( $this->preview['states'] as $state ) {
			$refs[] = (string) $state['url'];
		}

		foreach ( $this->modules as $module ) {
			if ( '' !== (string) $module['preview_url'] ) {
				$refs[] = (string) $module['preview_url'];
			}
		}

		return array_values( array_unique( array_filter( $refs, 'strlen' ) ) );
	}

	/**
	 * Declared events.
	 *
	 * @return array<string,array>
	 */
	public function events() {
		return $this->events;
	}

	/**
	 * Reports.
	 *
	 * @return array<string,array>
	 */
	public function reports() {
		return $this->reports;
	}

	/**
	 * One report.
	 *
	 * @param string $id Report id.
	 * @return array|null
	 */
	public function report( $id ) {
		return isset( $this->reports[ $id ] ) ? $this->reports[ $id ] : null;
	}

	/**
	 * Analytics options: retention_days, ga4, attribution_days.
	 *
	 * @return array
	 */
	public function analytics() {
		return $this->analytics;
	}

	/**
	 * Emails.
	 *
	 * @return array<string,array>
	 */
	public function emails() {
		return $this->emails;
	}

	/**
	 * Product edit panel (empty array when the schema has none).
	 *
	 * @return array
	 */
	public function product_panel() {
		return $this->product_panel;
	}

	/**
	 * One email.
	 *
	 * @param string $id Email id.
	 * @return array|null
	 */
	public function email( $id ) {
		return isset( $this->emails[ $id ] ) ? $this->emails[ $id ] : null;
	}

	/**
	 * Does a field of this type exist.
	 *
	 * @param string $type Type.
	 * @return bool
	 */
	public function has_field_type( $type ) {
		foreach ( $this->fields as $field ) {
			if ( $field['type'] === $type ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Site roles for the rules builder: `[{ value, label }]`.
	 *
	 * @return array[]
	 */
	public static function roles() {

		if ( ! function_exists( 'wp_roles' ) ) {
			return array();
		}

		$out = array();

		foreach ( wp_roles()->get_names() as $value => $label ) {
			$out[] = array(
				'value' => (string) $value,
				'label' => function_exists( 'translate_user_role' ) ? translate_user_role( $label ) : (string) $label,
			);
		}

		$out[] = array(
			'value' => 'guest',
			'label' => __( 'Guest (not logged in)', 'xt-framework' ),
		);

		return $out;
	}

	// ----- REST output. -----

	/**
	 * The active theme's colour palette (theme.json), so colour fields offer the store's own presets.
	 *
	 * Theme colours come first, then the default palette; duplicates by slug are dropped.
	 *
	 * @return array<int, array{slug: string, name: string, color: string}>
	 */
	public static function theme_palette() {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return array();
		}
		$palette = wp_get_global_settings( array( 'color', 'palette' ) );
		$out     = array();
		$seen    = array();
		foreach ( array( 'theme', 'custom', 'default' ) as $origin ) {
			if ( empty( $palette[ $origin ] ) || ! is_array( $palette[ $origin ] ) ) {
				continue;
			}
			foreach ( $palette[ $origin ] as $entry ) {
				if ( empty( $entry['slug'] ) || empty( $entry['color'] ) || isset( $seen[ $entry['slug'] ] ) ) {
					continue;
				}
				$seen[ $entry['slug'] ] = true;
				$out[]                  = array(
					'slug'  => (string) $entry['slug'],
					'name'  => isset( $entry['name'] ) ? (string) $entry['name'] : (string) $entry['slug'],
					'color' => (string) $entry['color'],
				);
			}
			if ( 'theme' === $origin && count( $out ) >= 4 ) {
				break; // A theme palette is enough; the core defaults would only add noise.
			}
		}
		return $out;
	}

	/**
	 * Schema JSON for the admin app (contract section 3).
	 *
	 * Context keys: is_pro (bool), modules (id => bool), can_edit (bool), rest_base, nonce,
	 * upgrade_url, trial_url (string|null), resolve_url (callable resolving a preview reference),
	 * checklist_state (callable, see set_checklist_state(); default: the one Services set).
	 *
	 * @param array $context Context.
	 * @return array
	 */
	public function to_rest( array $context = array() ) {

		$context = array_merge(
			array(
				'is_pro'          => false,
				'modules'         => array(),
				'can_edit'        => false,
				'rest_base'       => '',
				'nonce'           => '',
				'upgrade_url'     => '',
				'trial_url'       => null,
				'resolve_url'     => null,
				'checklist_state' => $this->checklist_state,
			),
			$context
		);

		$is_pro    = (bool) $context['is_pro'];
		$modules   = (array) $context['modules'];
		$checklist = $this->checklist_to_rest( $context['checklist_state'] );

		$fields = array();
		foreach ( $this->fields as $field ) {
			$fields[] = $this->field_to_rest( $field, $is_pro, $modules );
		}

		$sections = array();
		foreach ( $this->sections as $section ) {
			$section['locked']   = 'pro' === $section['tier'] && ! $is_pro;
			$section['inModule'] = '' === $section['module'] || ! empty( $modules[ $section['module'] ] );
			$sections[]          = $section;
		}

		$module_list = array();
		foreach ( $this->modules as $id => $module ) {
			unset( $module['class'] );
			$module['locked'] = $module['locked'] || ( 'pro' === $module['tier'] && ! $is_pro );
			$module['core']   = (bool) $this->modules[ $id ]['locked'];
			$module['on']     = ! empty( $modules[ $id ] );
			$module_list[]    = $module;
		}

		$preview     = $this->preview;
		$preview_url = array();
		$resolve     = is_callable( $context['resolve_url'] ) ? $context['resolve_url'] : null;

		foreach ( $this->preview_refs() as $ref ) {
			$preview_url[ $ref ] = $resolve ? (string) call_user_func( $resolve, $ref ) : '';
		}

		unset( $preview['product'] ); // The preview product callable stays on the server.

		$preview['resolvedUrl'] = isset( $preview_url[ $preview['url'] ] ) ? $preview_url[ $preview['url'] ] : '';
		foreach ( $preview['parts'] as $i => $part ) {
			// A part's `render` callable stays on the server: the app only learns that one exists.
			$preview['parts'][ $i ]['render'] = isset( $part['render'] ) && is_callable( $part['render'] );
		}
		foreach ( $preview['states'] as $i => $state ) {
			$preview['states'][ $i ]['resolvedUrl'] = isset( $preview_url[ $state['url'] ] ) ? $preview_url[ $state['url'] ] : '';
		}

		return array(
			'version'      => $this->version,
			'storage'      => array( 'type' => $this->storage['type'] ),
			'plugin'       => array(
				'slug'       => $this->plugin->slug(),
				'prefix'     => $this->plugin->prefix(),
				'name'       => $this->plugin->name(),
				'version'    => $this->plugin->version(),
				'tier'       => $is_pro ? 'pro' : 'free',
				'isPro'      => $is_pro,
				'upgradeUrl' => (string) $context['upgrade_url'],
				// The All Access nudge beside the Pro buttons (none for a Free-only plugin or with a bundle licence).
				'bundleUrl'  => self::bundle_nudge_url( (string) $context['upgrade_url'], $this->plugin->slug() . '/settings', $this->plugin ),
				'trialUrl'   => $context['trial_url'] ? (string) $context['trial_url'] : null,
				'wporg'      => $this->plugin->is_wporg(),
			),
			'capabilities' => array( 'canEdit' => (bool) $context['can_edit'] ),
			'breakpoints'  => Responsive::BREAKPOINTS,
			'restBase'     => (string) $context['rest_base'],
			'nonce'        => (string) $context['nonce'],
			'previewUrl'   => (object) $preview_url,
			'groups'       => array_values( $this->groups ),
			'sections'     => $sections,
			'fields'       => $fields,
			'modules'      => $module_list,
			'preview'      => $preview,
			'wizard'       => $this->wizard,
			'proFeatures'  => $this->pro_features,
			'palette'      => self::theme_palette(),
			'events'       => array_values(
				array_map(
					function ( $event ) {
						return array(
							'id'     => $event['id'],
							'label'  => $event['label'],
							'object' => $event['object'],
						);
					},
					$this->events
				)
			),
			'reports'      => array_values(
				array_map(
					function ( $report ) use ( $is_pro ) {
						return array(
							'id'     => $report['id'],
							'title'  => $report['title'],
							'type'   => $report['type'],
							'tier'   => $report['tier'],
							'locked' => 'pro' === $report['tier'] && ! $is_pro,
							'event'  => isset( $report['event'] ) ? (string) $report['event'] : '',
							'events' => isset( $report['events'] ) ? array_values( (array) $report['events'] ) : array(),
							'limit'  => isset( $report['limit'] ) ? (int) $report['limit'] : 0,
						) + ( 'funnel' === $report['type'] ? array( 'email' => (string) $report['email'] ) : array() );
					},
					$this->reports
				)
			),
			'analytics'    => array(
				'enabled'         => (bool) $this->events,
				'retentionDays'   => $this->analytics['retention_days'],
				'ga4'             => $this->analytics['ga4'],
				'attributionDays' => $this->analytics['attribution_days'],
				'emptyText'       => isset( $this->analytics['empty_text'] ) ? $this->analytics['empty_text'] : '',
			),
			'emails'       => array_values(
				array_map(
					function ( $email ) use ( $is_pro ) {
						return array(
							'id'          => $email['id'],
							'title'       => (string) $email['title'],
							'description' => (string) $email['description'],
							'recipient'   => $email['recipient'],
							'tier'        => $email['tier'],
							'locked'      => 'pro' === $email['tier'] && ! $is_pro,
							'tracking'    => ! empty( $email['tracking'] ),
						) + ( isset( $email['kind'] ) ? array( 'kind' => $email['kind'] ) : array() );
					},
					$this->emails
				)
			),
			'roles'        => $this->has_field_type( 'rules' ) ? self::roles() : array(),
			'admin'        => $this->admin,
		) + $checklist;
	}

	/**
	 * Checklist for the admin app: `checklist: [{ id, title, description, done, action, doneIf? }]`
	 * and `checklistDismissed`. `doneIf` (show_if shape) is sent for field conditions so the app can
	 * re-evaluate after a save; callbacks are never sent.
	 *
	 * @param callable|null $resolver State resolver.
	 * @return array{checklist:array[],checklistDismissed:bool}
	 */
	protected function checklist_to_rest( $resolver ) {

		$state = array();

		if ( $this->checklist && is_callable( $resolver ) ) {
			$state = call_user_func( $resolver, $this->checklist );
			$state = is_array( $state ) ? $state : array();
		}

		$done  = isset( $state['done'] ) && is_array( $state['done'] ) ? $state['done'] : array();
		$items = array();

		foreach ( $this->checklist as $id => $item ) {
			$items[] = array(
				'id'          => $id,
				'title'       => $item['title'],
				'description' => $item['description'],
				'done'        => ! empty( $done[ $id ] ),
				'action'      => $item['action'],
			) + ( isset( $item['done_if']['condition'] ) ? array( 'doneIf' => $item['done_if']['condition'] ) : array() );
		}

		return array(
			'checklist'          => $items,
			'checklistDismissed' => ! empty( $state['dismissed'] ),
		);
	}

	/**
	 * A WordPress.org build lists no Pro choices at all (Pro is a separate plugin); other builds keep them.
	 *
	 * @param array $options Normalized options.
	 * @return array
	 */
	protected function free_options( array $options ) {

		if ( ! $this->plugin->is_wporg() ) {
			return $options;
		}

		return array_values(
			array_filter(
				$options,
				function ( $option ) {
					return ! isset( $option['tier'] ) || 'pro' !== $option['tier'];
				}
			)
		);
	}

	/**
	 * One field for the admin app.
	 *
	 * @param array $field   Field.
	 * @param bool  $is_pro  Licence state.
	 * @param array $modules Module states.
	 * @return array
	 */
	protected function field_to_rest( array $field, $is_pro, array $modules ) {

		$out = $field;

		unset( $out['sanitize'], $out['storage_keys'], $out['known_type'], $out['options_callback'] );

		if ( is_array( $out['css'] ) && array() === $out['css'] ) {
			$out['css'] = null;
		}
		if ( is_array( $out['preview'] ) && array() === $out['preview'] ) {
			$out['preview'] = null;
		}
		if ( is_array( $out['show_if'] ) && array() === $out['show_if'] ) {
			$out['show_if'] = null;
		}

		$out['jsonSchema'] = (object) $this->types->json_schema( $field );
		$out['locked']     = 'pro' === $field['tier'] && ! $is_pro;
		$out['inModule']   = '' === $field['module'] || ! empty( $modules[ $field['module'] ] );
		$out['readOnly']   = ! $field['writable'];
		$out['options']    = self::options_to_rest( self::with_option_details( $this->free_options( self::options_of( $field ) ), $field ) );

		unset( $out['option_descriptions'], $out['option_icons'] );
		if ( '' === $out['group'] ) {
			unset( $out['group'] );
		}
		if ( ! $out['essential'] ) {
			unset( $out['essential'] );
		}

		if ( empty( $field['secret'] ) ) {
			unset( $out['secret'], $out['constant'] );
		} else {
			// Never a value: the field only says whether a wp-config.php constant holds it (then it is read-only).
			$out['default']     = '';
			$out['constant']    = (string) $field['constant'];
			$out['constantSet'] = null !== Secrets::constant_value( $field );
			$out['readOnly']    = $out['constantSet'];
		}

		if ( 'term' === $field['type'] ) {
			$out['restBase'] = self::taxonomy_rest_base( $field['taxonomy'] );
		}

		if ( 'collection' === $field['type'] ) {
			$out['fields'] = array_map(
				function ( $sub ) {
					$sub['jsonSchema'] = (object) $this->types->item_schema( $sub );
					$sub['options']    = self::options_to_rest( $this->free_options( self::options_of( $sub ) ) );
					unset( $sub['options_callback'] );
					if ( 'term' === $sub['type'] ) {
						$sub['taxonomy'] = isset( $sub['taxonomy'] ) && is_string( $sub['taxonomy'] ) && '' !== $sub['taxonomy'] ? preg_replace( '/[^a-z0-9_-]/', '', strtolower( $sub['taxonomy'] ) ) : 'category';
						$sub['restBase'] = self::taxonomy_rest_base( $sub['taxonomy'] );
					}
					return $sub;
				},
				$this->types->sub_fields( $field )
			);
		}

		return $out;
	}

	/**
	 * Normalize a field's `preview.replay`.
	 *
	 * @param mixed $replay true, an action name, or array( action, target ).
	 * @return bool|string|array|null Null when invalid; false when off.
	 */
	public static function replay_spec( $replay ) {
		$action_ok = static function ( $a ) {
			return is_string( $a ) && preg_match( '/^[A-Za-z_$][A-Za-z0-9_$]*(?:\.[A-Za-z_$][A-Za-z0-9_$]*)*$/', $a );
		};
		if ( true === $replay || false === $replay ) {
			return $replay;
		}
		if ( is_string( $replay ) ) {
			return $action_ok( $replay ) ? $replay : null;
		}
		if ( is_array( $replay ) ) {
			$out = array();
			if ( isset( $replay['action'] ) ) {
				if ( ! $action_ok( $replay['action'] ) ) {
					return null;
				}
				$out['action'] = $replay['action'];
			}
			if ( isset( $replay['target'] ) ) {
				if ( ! is_string( $replay['target'] ) || '' === trim( $replay['target'] ) || strlen( $replay['target'] ) > 200 ) {
					return null;
				}
				$out['target'] = $replay['target'];
			}
			return $out ? $out : true;
		}
		return null;
	}

	/**
	 * The bundle link shown next to a plugin's Upgrade to Pro button: the Bundles section of the
	 * plugin's page on xplodedthemes.com (the bundles that include it), or the Bundles page. ''
	 * when the plugin sells no Pro (no upgrade link) or the site already has an XT bundle licence.
	 *
	 * @param string      $upgrade_url The plugin's upgrade link.
	 * @param string      $context     Where it is shown (utm_content).
	 * @param object|null $plugin      The plugin (Plugin_Context), for its page on our site.
	 * @return string
	 */
	public static function bundle_nudge_url( $upgrade_url, $context, $plugin = null ) {

		if ( '' === (string) $upgrade_url || ! function_exists( 'xtfw_bundles_url' ) ) {
			return '';
		}
		if ( function_exists( 'xtfw_bundle_active' ) && xtfw_bundle_active( (string) $context ) ) {
			return '';
		}

		return xtfw_bundles_url( (string) $context, self::product_page( $plugin ) );
	}

	/**
	 * A plugin's page on xplodedthemes.com, from its registration ('url'), or ''.
	 *
	 * @param object|null $plugin Plugin_Context.
	 * @return string
	 */
	public static function product_page( $plugin ) {

		$core = is_object( $plugin ) && method_exists( $plugin, 'core' ) ? $plugin->core() : null;
		$info = is_object( $core ) && method_exists( $core, 'plugin' ) ? $core->plugin() : null;

		return is_object( $info ) && method_exists( $info, 'url' ) ? (string) $info->url() : '';
	}
}
