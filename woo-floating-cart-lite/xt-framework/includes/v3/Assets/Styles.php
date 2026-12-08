<?php
/**
 * Non-render-blocking front-end stylesheets.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Assets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads chosen stylesheets without blocking the first paint: the `<link>` is printed with
 * `media="print"` and switched to its real media once loaded, with a `<noscript>` copy for
 * browsers without JavaScript. The handle, id and URL stay the same, so nothing that looks
 * for the stylesheet changes; only when the browser applies it does.
 *
 * Use it for CSS nothing in the first paint depends on (toasts, notices shown after an action).
 * `block()` wins over `defer()` for the same handle in a request, so a caller that knows the
 * stylesheet is needed at first paint (a notice printed in this page) keeps it blocking.
 *
 * Filter `xtfw_defer_style` (bool, $handle) turns deferral off per handle.
 */
class Styles {

	/**
	 * Deferred handles.
	 *
	 * @var array<string,bool>
	 */
	protected static $deferred = array();

	/**
	 * Handles a caller needs at first paint in this request.
	 *
	 * @var array<string,bool>
	 */
	protected static $blocking = array();

	/**
	 * The style_loader_tag filter is added.
	 *
	 * @var bool
	 */
	protected static $hooked = false;

	/**
	 * Load the stylesheet without blocking render (unless a caller blocked it or the filter says no).
	 *
	 * @param string $handle Style handle.
	 * @return bool Whether it is deferred.
	 */
	public static function defer( $handle ) {

		if ( isset( self::$blocking[ $handle ] ) || ! apply_filters( 'xtfw_defer_style', true, $handle ) ) {
			return false;
		}

		self::$deferred[ $handle ] = true;

		if ( ! self::$hooked ) {
			add_filter( 'style_loader_tag', array( __CLASS__, 'tag' ), 20, 4 );
			self::$hooked = true;
		}

		return true;
	}

	/**
	 * The stylesheet is needed at first paint in this request: print it as a normal (blocking) link.
	 *
	 * @param string $handle Style handle.
	 * @return void
	 */
	public static function block( $handle ) {
		self::$blocking[ $handle ] = true;
		unset( self::$deferred[ $handle ] );
	}

	/**
	 * Whether the handle is deferred in this request.
	 *
	 * @param string $handle Style handle.
	 * @return bool
	 */
	public static function is_deferred( $handle ) {
		return ! empty( self::$deferred[ $handle ] );
	}

	/**
	 * Forget the request's choices (tests, long-running processes).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$deferred = array();
		self::$blocking = array();
	}

	/**
	 * Rewrite a deferred stylesheet's tag (style_loader_tag).
	 *
	 * @param string $tag    The `<link>` tag.
	 * @param string $handle Handle.
	 * @param string $href   URL.
	 * @param string $media  Media.
	 * @return string
	 */
	public static function tag( $tag, $handle, $href = '', $media = '' ) {

		if ( empty( self::$deferred[ $handle ] ) || ( function_exists( 'is_admin' ) && is_admin() ) || false !== stripos( $tag, 'onload=' ) ) {
			return $tag;
		}

		// Only stylesheets meant for the screen; a print stylesheet already does not block.
		$media = '' === (string) $media ? 'all' : (string) $media;
		if ( 'print' === $media || ! preg_match( '/^[a-z0-9\s(),:.\-]+$/i', $media ) ) {
			return $tag;
		}

		$onload = ' media="print" onload="this.media=\'' . $media . '\';this.onload=null"';
		$async  = preg_replace( '/\smedia=([\'"])[^\'"]*\1/', $onload, $tag, 1, $count );
		if ( ! $count ) {
			$async = preg_replace( '/\s*\/?>/', $onload . ' />', $tag, 1, $count );
		}
		if ( ! $count || null === $async ) {
			return $tag;
		}

		// The <noscript> copy has no id, so the page keeps one element per id.
		$fallback = preg_replace( '/\sid=([\'"])[^\'"]*\1/', '', trim( $tag ), 1 );

		return rtrim( $async ) . '<noscript>' . $fallback . '</noscript>' . "\n";
	}
}
