<?php
/**
 * A WooCommerce email built from a schema email declaration.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Emails;

use XTFW\Core\Framework;
use XTFW\I18n\Translator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One instance per declared email (`emails[]`), registered on `woocommerce_email_classes` under the
 * id `xtfw_{plugin_slug}_{id}`, so it is listed under WooCommerce → Settings → Emails (subject,
 * heading, enabled, recipient for admin emails) and sent with the store's header, footer and styles.
 *
 * Only loaded when WooCommerce is (the class extends WC_Email).
 *
 * Templates: the declaration's `template` (HTML) and `template_plain` files, overridable in the
 * theme at `{theme}/{plugin-slug}/emails/{file name}` and `{theme}/{plugin-slug}/emails/plain/{file name}`.
 * They get `$email_heading`, `$email`, `$sent_to_admin`, `$plain_text`, `$additional_content`,
 * `$unsubscribe_url` and the send arguments (`product_id` / `order_id` / `user_id` also arrive as
 * `$product` / `$order` / `$user`).
 */
class Email extends \WC_Email {

	/**
	 * Declaration.
	 *
	 * @var array
	 */
	public $definition = array();

	/**
	 * Plugin slug.
	 *
	 * @var string
	 */
	public $plugin_slug = '';

	/**
	 * Arguments of the current send.
	 *
	 * @var array
	 */
	public $args = array();

	/**
	 * Unsubscribe URL of the current recipient.
	 *
	 * @var string
	 */
	public $unsubscribe_url = '';

	/**
	 * Tracking of the current send (`{ plugin, email, send, object }`), null when it is not tracked.
	 *
	 * @var array|null
	 */
	public $tracking = null;

	/**
	 * WooCommerce email id of a declaration.
	 *
	 * @param string $plugin_slug Plugin slug.
	 * @param string $email_id    Email id.
	 * @return string
	 */
	public static function wc_id( $plugin_slug, $email_id ) {
		return 'xtfw_' . str_replace( '-', '_', sanitize_key( $plugin_slug ) ) . '_' . $email_id;
	}

	/**
	 * Constructor.
	 *
	 * @param array  $definition  Normalized declaration (Schema::email()).
	 * @param string $plugin_slug Plugin slug.
	 */
	public function __construct( array $definition, $plugin_slug ) {

		$this->definition     = $definition;
		$this->plugin_slug    = (string) $plugin_slug;
		$this->id             = self::wc_id( $plugin_slug, $definition['id'] );
		$this->title          = (string) $definition['title'];
		$this->description    = (string) $definition['description'];
		$this->customer_email = 'customer' === $definition['recipient'];
		$this->template_html  = 'emails/' . basename( (string) $definition['template'] );
		$this->template_plain = '' !== (string) $definition['template_plain'] ? 'emails/plain/' . basename( (string) $definition['template_plain'] ) : '';
		$this->template_base  = '' !== (string) $definition['template'] ? trailingslashit( dirname( dirname( (string) $definition['template'] ) ) ) : '';
		$this->placeholders   = array();

		parent::__construct();

		if ( ! $this->customer_email ) {
			$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
		}
	}

	/**
	 * Settings fields: WooCommerce's, with the declared default for "enabled".
	 *
	 * @return void
	 */
	public function init_form_fields() {

		parent::init_form_fields();

		if ( isset( $this->form_fields['enabled'] ) ) {
			$this->form_fields['enabled']['default'] = ! empty( $this->definition['enabled_default'] ) ? 'yes' : 'no';
		}

		if ( $this->customer_email ) {
			unset( $this->form_fields['recipient'] );
		}
	}

	/**
	 * A setting of the email. A stored subject, heading or additional content reads in the recipient's
	 * language while the email is sent (XTFW\I18n\Translator, WPML / Polylang); the WooCommerce settings
	 * screen and defaults (already translated by `__()`) are unchanged.
	 *
	 * @param string $key         Setting.
	 * @param mixed  $empty_value Value when empty.
	 * @return mixed
	 */
	public function get_option( $key, $empty_value = null ) {

		$value = parent::get_option( $key, $empty_value );

		if ( ! isset( Translator::EMAIL_KEYS[ $key ] ) || ! is_string( $value ) || ! Translator::is_active() ) {
			return $value;
		}

		$stored = get_option( $this->get_option_key(), array() );

		if ( ! is_array( $stored ) || ! isset( $stored[ $key ] ) || $stored[ $key ] !== $value ) {
			return $value;
		}

		$services = Framework::services( $this->plugin_slug );

		return $services ? $services->i18n()->translate_email( (string) $this->definition['id'], $key, $value ) : $value;
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return (string) $this->definition['subject'];
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return (string) $this->definition['heading'];
	}

	/**
	 * Load related objects for ids in the arguments.
	 *
	 * @param array $args Arguments.
	 * @return array
	 */
	public static function hydrate( array $args ) {

		if ( isset( $args['product_id'] ) && ! isset( $args['product'] ) && function_exists( 'wc_get_product' ) ) {
			$args['product'] = wc_get_product( (int) $args['product_id'] );
		}

		if ( isset( $args['order_id'] ) && ! isset( $args['order'] ) && function_exists( 'wc_get_order' ) ) {
			$args['order'] = wc_get_order( (int) $args['order_id'] );
		}

		if ( isset( $args['user_id'] ) && ! isset( $args['user'] ) ) {
			$args['user'] = get_userdata( (int) $args['user_id'] );
		}

		return $args;
	}

	/**
	 * `{key}` placeholders from the arguments (scalars, and objects with a name).
	 *
	 * @param array $args Arguments.
	 * @return array
	 */
	public static function placeholders_for( array $args ) {

		$out = array();

		foreach ( $args as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$out[ '{' . $key . '}' ] = (string) $value;
			} elseif ( is_object( $value ) && method_exists( $value, 'get_name' ) ) {
				$out[ '{' . $key . '}' ] = wp_strip_all_tags( (string) $value->get_name() );
			} elseif ( is_object( $value ) && isset( $value->display_name ) ) {
				$out[ '{' . $key . '}' ] = (string) $value->display_name;
			}
		}

		return $out;
	}

	/**
	 * Prepare a send without sending (also used by the preview).
	 *
	 * @param string $recipient Address.
	 * @param array  $args      Arguments.
	 * @return void
	 */
	public function prepare( $recipient, array $args ) {

		$this->args            = self::hydrate( $args );
		$this->placeholders    = array_merge( $this->placeholders, self::placeholders_for( $this->args ) );
		$this->unsubscribe_url = '' !== (string) $recipient ? Unsubscribe::url( $this->plugin_slug, $this->definition['id'], $recipient ) : '';

		if ( $this->customer_email ) {
			$this->recipient = (string) $recipient;
		}

		if ( isset( $this->args['product'] ) && is_object( $this->args['product'] ) ) {
			$this->object = $this->args['product'];
		}
	}

	/**
	 * Send to one recipient.
	 *
	 * @param string $recipient Address (customer emails); admin emails go to the configured recipient.
	 * @param array  $args      Arguments.
	 * @return bool Sent.
	 */
	public function trigger( $recipient, array $args = array() ) {

		// Translatable settings read while rendering (subject, heading, plugin text in the template) are
		// translated even when the send runs in an admin request, cron or WP-CLI.
		Translator::push( true );

		try {
			return $this->send_now( $recipient, $args );
		} finally {
			Translator::pop();
		}
	}

	/**
	 * Send to one recipient (trigger() without the translation scope).
	 *
	 * @param string $recipient Address.
	 * @param array  $args      Arguments.
	 * @return bool Sent.
	 */
	protected function send_now( $recipient, array $args ) {

		$this->setup_locale();
		$this->prepare( $recipient, $args );

		$sent = false;

		if ( $this->is_enabled() && $this->get_recipient() ) {

			$this->tracking = Tracking::enabled( $this->plugin_slug, $this->definition['id'], $this->definition ) ? $this->tracking_context() : null;

			$sent = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );

			if ( $sent && $this->tracking ) {
				Tracking::instance()->record_sent( $this->tracking );
			}

			$this->tracking = null;
		}

		$this->restore_locale();

		return $sent;
	}

	/**
	 * Tracking context of a new send: a fresh send id and the send's product.
	 *
	 * @return array
	 */
	public function tracking_context() {

		$object = 0;

		if ( isset( $this->args['product'] ) && is_object( $this->args['product'] ) && method_exists( $this->args['product'], 'get_id' ) ) {
			$object = (int) $this->args['product']->get_id();
		} elseif ( isset( $this->args['product_id'] ) ) {
			$object = (int) $this->args['product_id'];
		}

		return array(
			'plugin' => $this->plugin_slug,
			'email'  => (string) $this->definition['id'],
			'send'   => Tracking::new_send_id(),
			'object' => $object,
		);
	}

	/**
	 * Headers with List-Unsubscribe (RFC 8058 one-click).
	 *
	 * @return string
	 */
	public function get_headers() {

		$headers = parent::get_headers();

		if ( '' !== $this->unsubscribe_url ) {
			$headers .= 'List-Unsubscribe: <' . esc_url_raw( $this->unsubscribe_url ) . ">\r\n";
			$headers .= "List-Unsubscribe-Post: List-Unsubscribe=One-Click\r\n";
		}

		return $headers;
	}

	/**
	 * Locate a template: theme override first, then the plugin's file.
	 *
	 * @param bool $plain Plain-text variant.
	 * @return string Path, or '' when there is none.
	 */
	public function locate( $plain = false ) {

		$file = (string) ( $plain ? $this->definition['template_plain'] : $this->definition['template'] );

		if ( '' === $file ) {
			return '';
		}

		$relative = $this->plugin_slug . '/emails/' . ( $plain ? 'plain/' : '' ) . basename( $file );
		$theme    = function_exists( 'locate_template' ) ? locate_template( array( $relative ) ) : '';
		$path     = $theme ? $theme : $file;

		/**
		 * Path of an XT email template.
		 *
		 * @param string $path  Path.
		 * @param Email  $email Email.
		 * @param bool   $plain Plain-text variant.
		 */
		$path = (string) apply_filters( 'xtfw_email_template', $path, $this, $plain );

		return is_readable( $path ) ? $path : '';
	}

	/**
	 * Template variables.
	 *
	 * @param bool $plain Plain text.
	 * @return array
	 */
	public function template_args( $plain ) {
		return array_merge(
			$this->args,
			array(
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => ! $this->customer_email,
				'plain_text'         => (bool) $plain,
				'email'              => $this,
				'unsubscribe_url'    => $this->unsubscribe_url,
			)
		);
	}

	/**
	 * Render a template file.
	 *
	 * @param bool $plain Plain text.
	 * @return string
	 */
	protected function render( $plain ) {

		$path = $this->locate( $plain );

		if ( '' === $path ) {
			return '';
		}

		$vars = $this->template_args( $plain );

		ob_start();
		// The template file is a closure argument: EXTR_SKIP keeps any `xtfw_email_template_file` key
		// in the email arguments from replacing it.
		( function ( $xtfw_email_template_file, $xtfw_email_template_vars ) {
			extract( (array) $xtfw_email_template_vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Template variables, as wc_get_template(); EXTR_SKIP keeps the path.
			include $xtfw_email_template_file;
		} )( $path, $vars );

		return (string) ob_get_clean();
	}

	/**
	 * HTML content.
	 *
	 * @return string
	 */
	public function get_content_html() {

		$html = $this->render( false );

		// Tracked sends only (trigger()); previews and test sends are never tracked.
		return $this->tracking ? Tracking::apply( $html, $this->tracking, array( $this->unsubscribe_url ) ) : $html;
	}

	/**
	 * Plain content (falls back to the HTML stripped of tags).
	 *
	 * @return string
	 */
	public function get_content_plain() {

		$plain = $this->render( true );

		return '' !== $plain ? $plain : wp_strip_all_tags( $this->render( false ) );
	}
}
