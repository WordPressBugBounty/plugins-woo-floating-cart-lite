<?php
/**
 * SVG sanitizing and the scoped SVG upload of icon fields.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

use XTFW\Core\Framework;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inline icon markup from schemas and SVG files uploaded for an icon field (`allow_custom`) keep
 * only shapes: the elements and geometry/presentation attributes of the allowlist below. No
 * scripts, event handlers, styles, links, foreign objects, entities or other namespaces.
 *
 * SVG uploads are allowed only for a request that names an icon field allowing custom icons
 * (`xtfw_svg_field=<plugin slug>:<field id>`) by a user who can upload files and edit that
 * plugin's settings; the uploaded file is rewritten with the sanitized markup first.
 */
class Svg {

	/**
	 * Request parameter set by the admin app's upload control.
	 */
	const PARAM = 'xtfw_svg_field';

	/**
	 * SVG namespace.
	 */
	const NS = 'http://www.w3.org/2000/svg';

	/**
	 * Largest markup accepted (bytes).
	 */
	const MAX_BYTES = 1048576;

	/**
	 * Allowed elements.
	 *
	 * @var string[]
	 */
	const ELEMENTS = array( 'svg', 'path', 'circle', 'rect', 'g', 'line', 'polyline', 'polygon', 'ellipse' );

	/**
	 * Allowed attributes (their canonical case).
	 *
	 * @var string[]
	 */
	const ATTRIBUTES = array(
		'viewBox',
		'xmlns',
		'width',
		'height',
		'd',
		'cx',
		'cy',
		'r',
		'rx',
		'ry',
		'x',
		'y',
		'x1',
		'y1',
		'x2',
		'y2',
		'points',
		'transform',
		'fill',
		'stroke',
		'stroke-width',
		'stroke-linecap',
		'stroke-linejoin',
		'fill-rule',
		'clip-rule',
		'opacity',
		'fill-opacity',
		'stroke-opacity',
	);

	/**
	 * Hooks added.
	 *
	 * @var bool
	 */
	protected static $hooked = false;

	/**
	 * The wp_kses allowlist (attribute names lower-cased, as kses compares them).
	 *
	 * @return array<string,array<string,bool>>
	 */
	public static function kses_allowlist() {

		$attributes = array();

		foreach ( self::ATTRIBUTES as $name ) {
			$attributes[ strtolower( $name ) ] = true;
		}

		return array_fill_keys( self::ELEMENTS, $attributes );
	}

	/**
	 * Sanitize SVG markup.
	 *
	 * The markup is parsed as XML and rebuilt from the allowlist only (when the DOM extension is
	 * there), then run through wp_kses with the same allowlist (in WordPress). Disallowed elements
	 * are dropped with their content. Returns '' when nothing usable is left or the markup cannot
	 * be read.
	 *
	 * @param mixed $markup SVG markup.
	 * @return string
	 */
	public static function sanitize( $markup ) {

		if ( ! is_string( $markup ) || '' === trim( $markup ) || strlen( $markup ) > self::MAX_BYTES ) {
			return '';
		}

		$markup = self::strip_prolog( $markup );

		// Entities could expand (or reach outside); a plain icon never needs them.
		if ( false !== stripos( $markup, '<!ENTITY' ) || false !== stripos( $markup, '<!DOCTYPE' ) ) {
			return '';
		}

		if ( class_exists( 'DOMDocument' ) ) {
			$markup = self::rebuild( $markup );
		}

		if ( '' !== $markup && function_exists( 'wp_kses' ) ) {
			$markup = wp_kses( $markup, self::kses_allowlist(), array() );
			// kses lower-cases attribute names; SVG needs viewBox.
			$markup = preg_replace( '/(<svg\b[^>]*\s)viewbox=/i', '$1viewBox=', $markup );
		}

		$markup = trim( (string) $markup );

		return preg_match( '/^<svg\b[^>]*>.*<(path|circle|rect|line|polyline|polygon|ellipse)\b/is', $markup ) ? $markup : '';
	}

	/**
	 * Drop the XML declaration, comments and a DOCTYPE without an internal subset.
	 *
	 * @param string $markup Markup.
	 * @return string
	 */
	protected static function strip_prolog( $markup ) {

		$markup = preg_replace( '/^\xEF\xBB\xBF/', '', $markup );
		$markup = preg_replace( '/<\?xml\b.*?\?>/is', '', $markup );
		$markup = preg_replace( '/<!--.*?-->/s', '', $markup );
		$markup = preg_replace( '/<!DOCTYPE\s+svg\b[^>\[]*>/i', '', $markup );

		return trim( (string) $markup );
	}

	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property names.

	/**
	 * Parse as XML and write back only allowed elements and attributes.
	 *
	 * @param string $markup Markup.
	 * @return string
	 */
	protected static function rebuild( $markup ) {

		$doc      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $doc->loadXML( $markup, LIBXML_NONET | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded || ! $doc->documentElement || 'svg' !== strtolower( $doc->documentElement->localName ) || ! self::is_svg_namespace( $doc->documentElement ) ) {
			return '';
		}

		return self::element( $doc->documentElement, true );
	}

	/**
	 * Element in the SVG namespace (or none, for inline markup without xmlns).
	 *
	 * @param \DOMNode $node Node.
	 * @return bool
	 */
	protected static function is_svg_namespace( \DOMNode $node ) {
		return null === $node->namespaceURI || '' === $node->namespaceURI || self::NS === $node->namespaceURI;
	}

	/**
	 * One allowed element as markup.
	 *
	 * @param \DOMElement $node Element.
	 * @param bool        $root Root element.
	 * @return string
	 */
	protected static function element( \DOMElement $node, $root = false ) {

		$name = strtolower( $node->localName );

		if ( ! in_array( $name, self::ELEMENTS, true ) || ! self::is_svg_namespace( $node ) || ( 'svg' === $name && ! $root ) ) {
			return '';
		}

		$out = '<' . $name;

		if ( $root ) {
			$out .= ' xmlns="' . self::NS . '"';
		}

		$canonical = array_combine( array_map( 'strtolower', self::ATTRIBUTES ), self::ATTRIBUTES );

		foreach ( $node->attributes as $attribute ) {

			// Namespaced attributes (xlink:href, inkscape:…) are never kept.
			if ( null !== $attribute->namespaceURI && '' !== $attribute->namespaceURI ) {
				continue;
			}

			$key = strtolower( $attribute->localName );

			if ( 'xmlns' === $key || ! isset( $canonical[ $key ] ) ) {
				continue;
			}

			$value = trim( (string) $attribute->value );

			if ( ! self::safe_value( $value ) ) {
				continue;
			}

			$out .= ' ' . $canonical[ $key ] . '="' . htmlspecialchars( $value, ENT_QUOTES | ENT_XML1, 'UTF-8' ) . '"';
		}

		$children = '';

		foreach ( $node->childNodes as $child ) {
			if ( $child instanceof \DOMElement ) {
				$children .= self::element( $child );
			}
		}

		return '' === $children ? $out . '/>' : $out . '>' . $children . '</' . $name . '>';
	}

	// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

	/**
	 * Attribute values hold numbers, path data, colours and keywords; nothing that loads or runs.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	protected static function safe_value( $value ) {
		return strlen( $value ) <= 65536 && ! preg_match( '/[<>"`\\\\]|url\s*\(|expression\s*\(|script\s*:|&#|data\s*:/i', $value );
	}

	// ----- Scoped SVG upload. -----

	/**
	 * Add the upload filters (once for every plugin).
	 *
	 * @return void
	 */
	public static function hooks() {

		if ( self::$hooked ) {
			return;
		}

		self::$hooked = true;

		add_filter( 'upload_mimes', array( __CLASS__, 'upload_mimes' ) );
		add_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'check_filetype' ), 10, 4 );
		add_filter( 'wp_handle_upload_prefilter', array( __CLASS__, 'prefilter' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( __CLASS__, 'prefilter' ) );
		add_filter( 'plupload_default_settings', array( __CLASS__, 'plupload_settings' ) );
	}

	/**
	 * On the settings page of a plugin with an uploadable icon field, let the browser uploader pick
	 * .svg files when it filters by extension (the server still decides, see requested_field()).
	 *
	 * @param array $settings Plupload defaults.
	 * @return array
	 */
	public static function plupload_settings( $settings ) {

		if ( ! is_array( $settings ) || ! isset( $settings['filters']['mime_types'][0]['extensions'] ) || ! is_string( $settings['filters']['mime_types'][0]['extensions'] ) ) {
			return $settings;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compares the admin page slug.
		$page       = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$extensions = explode( ',', $settings['filters']['mime_types'][0]['extensions'] );

		if ( '' === $page || in_array( 'svg', $extensions, true ) ) {
			return $settings;
		}

		foreach ( (array) Framework::services() as $services ) {
			if ( $services->plugin()->menu_slug() !== $page ) {
				continue;
			}
			foreach ( $services->schema()->fields() as $field ) {
				if ( self::allows_custom( $field ) ) {
					$settings['filters']['mime_types'][0]['extensions'] = implode( ',', array_merge( $extensions, array( 'svg' ) ) );
					return $settings;
				}
			}
		}

		return $settings;
	}

	/**
	 * Forget the hooks flag (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$hooked = false;
	}

	/**
	 * The icon field named by the request, when it allows custom icons and the user may upload for it.
	 *
	 * @return array|null Field.
	 */
	public static function requested_field() {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Upload requests are nonce-checked by WordPress (async-upload.php, REST); this only scopes the allowed types.
		$param = isset( $_REQUEST[ self::PARAM ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ self::PARAM ] ) ) : '';

		if ( ! preg_match( '/^([A-Za-z0-9_-]+):([A-Za-z0-9_-]+)$/', $param, $m ) ) {
			return null;
		}

		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'upload_files' ) ) {
			return null;
		}

		$services = Framework::services( $m[1] );

		if ( ! $services || ! current_user_can( $services->plugin()->capability() ) ) {
			return null;
		}

		$field = $services->schema()->field( $m[2] );

		return self::allows_custom( $field ) ? $field : null;
	}

	/**
	 * Is this an icon field that accepts uploaded SVGs.
	 *
	 * @param array|null $field Field.
	 * @return bool
	 */
	public static function allows_custom( $field ) {
		return is_array( $field ) && isset( $field['type'] ) && 'icon' === $field['type'] && ! empty( $field['allow_custom'] );
	}

	/**
	 * Allow .svg for the scoped request.
	 *
	 * @param array $mimes Extension => mime.
	 * @return array
	 */
	public static function upload_mimes( $mimes ) {

		if ( is_array( $mimes ) && self::requested_field() ) {
			$mimes['svg'] = 'image/svg+xml';
		}

		return $mimes;
	}

	/**
	 * WordPress cannot sniff SVG as an image: trust the extension for the scoped request (the
	 * contents were rewritten by prefilter() already).
	 *
	 * @param array  $data     { ext, type, proper_filename }.
	 * @param string $file     Temporary path.
	 * @param string $filename Original name.
	 * @param array  $mimes    Allowed mimes.
	 * @return array
	 */
	public static function check_filetype( $data, $file, $filename, $mimes ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Filter signature.

		if ( ! self::is_svg_name( $filename ) || ! is_array( $mimes ) || ! in_array( 'image/svg+xml', $mimes, true ) || ! self::requested_field() ) {
			return $data;
		}

		return array(
			'ext'             => 'svg',
			'type'            => 'image/svg+xml',
			'proper_filename' => is_array( $data ) && isset( $data['proper_filename'] ) ? $data['proper_filename'] : false,
		);
	}

	/**
	 * Rewrite an uploaded SVG with its sanitized markup; refuse it when nothing is left.
	 *
	 * @param array $file Upload ($_FILES item).
	 * @return array
	 */
	public static function prefilter( $file ) {

		if ( ! is_array( $file ) || empty( $file['name'] ) || ! self::is_svg_name( $file['name'] ) ) {
			return $file;
		}

		if ( ! self::requested_field() ) {
			return $file;
		}

		$path     = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$contents = '' !== $path && is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local temporary upload.
		$clean    = false !== $contents ? self::sanitize( $contents ) : '';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local temporary upload.
		if ( '' === $clean || false === file_put_contents( $path, $clean ) ) {
			$file['error'] = __( 'This SVG has no shapes the icon field can use, or it contains content that is not allowed.', 'xt-framework' );
			return $file;
		}

		$file['size'] = strlen( $clean );
		$file['type'] = 'image/svg+xml';

		return $file;
	}

	/**
	 * File name ends in .svg.
	 *
	 * @param mixed $name File name.
	 * @return bool
	 */
	protected static function is_svg_name( $name ) {
		return is_string( $name ) && (bool) preg_match( '/\.svg$/i', $name );
	}

	/**
	 * Is the attachment an uploaded SVG.
	 *
	 * @param int $id Attachment id.
	 * @return bool
	 */
	public static function is_svg_attachment( $id ) {
		return $id > 0 && 'attachment' === get_post_type( $id ) && 'image/svg+xml' === get_post_mime_type( $id );
	}
}
