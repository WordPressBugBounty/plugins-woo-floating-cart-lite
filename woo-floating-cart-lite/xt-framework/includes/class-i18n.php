<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'XTFW_i18n' ) ) {

	/**
	 * Define the internationalization functionality.
	 *
	 * Loads and defines the internationalization files for this plugin
	 * so that it is ready for translation.
	 *
	 * @since      1.0.0
	 * @package    XTFW_Framework
	 * @subpackage XTFW_Framework/includes
	 * @author     XplodedThemes
	 */
	class XTFW_i18n {

		private $textdomain;
		private $file;

		public function __construct( $textdomain, $file ) {

			$this->textdomain = $textdomain;
			$this->file       = $file;

			if ( did_action( 'plugins_loaded' ) ) {
				$this->load_plugin_textdomain();
			} else {
				add_action( 'plugins_loaded', array( $this, 'load_plugin_textdomain' ) );
			}

			// A translation with a broken placeholder (e.g. "Sconto 5%" for "Get %s off") makes
			// sprintf/printf throw a fatal error on PHP 8. Fall back to the original string instead.
			add_filter( 'gettext_' . $textdomain, array( $this, 'guard_translation' ), 10, 2 );
			add_filter( 'gettext_with_context_' . $textdomain, array( $this, 'guard_translation' ), 10, 2 );
			add_filter( 'ngettext_' . $textdomain, array( $this, 'guard_plural_translation' ), 10, 4 );
			add_filter( 'ngettext_with_context_' . $textdomain, array( $this, 'guard_plural_translation' ), 10, 4 );
		}

		/**
		 * Return the original text when the translation's placeholders could crash sprintf.
		 *
		 * @param string $translation Translated text.
		 * @param string $text        Original text.
		 *
		 * @return string
		 */
		public function guard_translation( $translation, $text ) {

			// Only strings with placeholders are used as sprintf formats; a plain "50%" is fine.
			if ( $translation === $text || ! is_string( $translation ) || strpos( $translation, '%' ) === false || strpos( (string) $text, '%' ) === false ) {
				return $translation;
			}

			$args = self::placeholder_args( $text, $stray );

			// An original with a literal "%" (e.g. "Up to 50% off") is not a sprintf format: keep its translation.
			if ( $stray ) {
				return $translation;
			}

			return $this->is_safe_translation( $translation, $args ) ? $translation : $text;
		}

		/**
		 * Plural version of guard_translation().
		 *
		 * @param string $translation Translated text.
		 * @param string $single      Original singular text.
		 * @param string $plural      Original plural text.
		 * @param int    $number      Number the plural form is chosen for.
		 *
		 * @return string
		 */
		public function guard_plural_translation( $translation, $single, $plural, $number ) {

			if ( ! is_string( $translation ) || strpos( $translation, '%' ) === false || strpos( $single . $plural, '%' ) === false ) {
				return $translation;
			}

			$args_single = self::placeholder_args( $single, $stray_single );
			$args_plural = self::placeholder_args( $plural, $stray_plural );

			// Originals with a literal "%" are not sprintf formats: keep the translation.
			if ( $stray_single || $stray_plural ) {
				return $translation;
			}

			$args = max( $args_single, $args_plural );

			if ( $this->is_safe_translation( $translation, $args ) ) {
				return $translation;
			}

			return ( 1 === (int) $number ) ? $single : $plural;
		}

		/**
		 * A translation is safe when every "%" is a valid sprintf placeholder (or "%%")
		 * and it never needs more arguments than the original string receives.
		 *
		 * @param string $translation Translated text.
		 * @param int    $max_args    Arguments the original string expects.
		 *
		 * @return bool
		 */
		private function is_safe_translation( $translation, $max_args ) {

			$args = self::placeholder_args( $translation, $stray );

			return ! $stray && $args <= $max_args;
		}

		/**
		 * Count the sprintf arguments a string needs.
		 *
		 * @param string $string The string to inspect.
		 * @param bool   $stray  Set to true when the string has a "%" that is not a valid placeholder.
		 *
		 * @return int
		 */
		private static function placeholder_args( $string, &$stray = false ) {

			$string = str_replace( '%%', '', (string) $string );
			$stray  = false;

			if ( strpos( $string, '%' ) === false ) {
				return 0;
			}

			$pattern = "/%(?:(\d+)\\$)?[-+ 0]*(?:'.)?\d*(?:\.\d+)?[bcdeEfFgGosuxX]/";

			preg_match_all( $pattern, $string, $matches );

			$stray = strpos( preg_replace( $pattern, '', $string ), '%' ) !== false;

			$sequential = 0;
			$positional = 0;

			foreach ( $matches[1] as $position ) {
				if ( '' === $position ) {
					$sequential++;
				} else {
					$positional = max( $positional, (int) $position );
				}
			}

			return max( $sequential, $positional );
		}

		/**
		 * Load the plugin text domain for translation.
		 *
		 * @since    1.0.0
		 */
		public function load_plugin_textdomain() {

			// phpcs:disable PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Loads translations bundled with the plugin for copies installed outside WordPress.org.
			load_plugin_textdomain(
				$this->textdomain,
				false,
				basename( dirname( $this->file ) ) . '/languages/'
			);
			// phpcs:enable PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
		}
	}

	// xtfw-legacy-alias:start -- Keeps the pre-2.5.19 class name working for plugins bundling an older copy.
	if ( ! class_exists( 'XT_Framework_i18n', false ) ) {
		class_alias( 'XTFW_i18n', 'XT_Framework_i18n' );
	}
	// xtfw-legacy-alias:end
}