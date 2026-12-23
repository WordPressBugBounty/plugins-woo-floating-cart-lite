<?php
/**
 * Emails of one plugin.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Emails;

use XTFW\Core\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers a plugin's declared emails with WooCommerce and renders previews and test sends for
 * the admin app. Created only when WooCommerce is active and the schema declares emails. Pro
 * emails are registered (and sent) only while the plugin is licensed; their preview always works.
 */
class Emails {

	/**
	 * Test sends per user per 10 minutes.
	 */
	const TEST_LIMIT = 5;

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
	 * Add the hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_filter( 'woocommerce_email_classes', array( $this, 'register' ) );
	}

	/**
	 * Add one Email per declaration (woocommerce_email_classes).
	 *
	 * @param array $emails Emails.
	 * @return array
	 */
	public function register( $emails ) {

		if ( ! class_exists( 'WC_Email' ) ) {
			return $emails;
		}

		$slug = $this->services->plugin()->slug();

		foreach ( $this->services->schema()->emails() as $id => $definition ) {

			if ( 'pro' === $definition['tier'] && ! $this->services->gate()->is_pro() ) {
				continue;
			}

			// Service mail does not go through WooCommerce.
			if ( Service::is_service( $definition ) ) {
				continue;
			}

			$emails[ Email::wc_id( $slug, $id ) ] = new Email( $definition, $slug );
		}

		return $emails;
	}

	/**
	 * Sample arguments of an email: its `preview_args` callable, if any.
	 *
	 * @param array $definition Declaration.
	 * @return array
	 */
	public function preview_args( array $definition ) {

		$callable = $definition['preview_args'];

		if ( ! $callable || ! is_callable( $callable ) ) {
			return array();
		}

		$args = call_user_func( $callable, $definition['id'] );

		return is_array( $args ) ? $args : array();
	}

	/**
	 * An Email for a declaration (the registered one when there is one).
	 *
	 * @param string $id Email id.
	 * @return Email|\WP_Error
	 */
	protected function email( $id ) {

		$definition = $this->services->schema()->email( (string) $id );

		if ( ! $definition ) {
			return new \WP_Error( 'xtfw_unknown_email', __( 'Unknown email.', 'xt-framework' ), array( 'status' => 404 ) );
		}

		if ( ! class_exists( 'WC_Email' ) || ! function_exists( 'WC' ) ) {
			return new \WP_Error( 'xtfw_no_woocommerce', __( 'Emails need WooCommerce.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		// Loads WooCommerce's email header, footer and styles.
		WC()->mailer();

		$email = Mailer::email( $this->services->plugin()->slug(), $id );

		return $email ? $email : new Email( $definition, $this->services->plugin()->slug() );
	}

	/**
	 * Render a preview: `{ subject, heading, html }`.
	 *
	 * @param string $id Email id.
	 * @return array|\WP_Error
	 */
	public function preview( $id ) {

		$definition = $this->services->schema()->email( (string) $id );

		if ( $definition && Service::is_service( $definition ) ) {
			return Service::render( $this->services->plugin()->slug(), $definition, $this->preview_args( $definition ) );
		}

		$email = $this->email( $id );

		if ( is_wp_error( $email ) ) {
			return $email;
		}

		$user = wp_get_current_user();

		$email->prepare( $user && $user->user_email ? $user->user_email : get_option( 'admin_email' ), $this->preview_args( $email->definition ) );

		return array(
			'subject' => $email->get_subject(),
			'heading' => $email->get_heading(),
			'html'    => $email->style_inline( $email->get_content_html() ),
		);
	}

	/**
	 * Send a test to the current user (at most TEST_LIMIT per 10 minutes) through WooCommerce's
	 * mailer (wp_mail, the store's email header, footer and inlined styles). Never tracked.
	 *
	 * @param string $id Email id.
	 * @return array|\WP_Error `{ sent: true, to: masked address }`, or `xtfw_mail_failed` (500) with wp_mail's error.
	 */
	public function send_test( $id ) {

		$definition = $this->services->schema()->email( (string) $id );

		if ( $definition && 'pro' === $definition['tier'] && ! $this->services->gate()->is_pro() ) {
			$locked = \XTFW\Access\Gate::lock_error( 'email' );
			if ( $locked ) {
				return $locked;
			}
		}

		$service = $definition && Service::is_service( $definition );
		$email   = $service ? null : $this->email( $id );

		if ( is_wp_error( $email ) ) {
			return $email;
		}

		$user = wp_get_current_user();

		if ( ! $user || ! is_email( $user->user_email ) ) {
			return new \WP_Error( 'xtfw_no_address', __( 'Your account has no email address.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		$key   = 'xtfw_email_test_' . (int) $user->ID;
		$count = (int) get_transient( $key );

		if ( $count >= self::TEST_LIMIT ) {
			return new \WP_Error( 'xtfw_rate_limited', __( 'Too many test emails. Try again in a few minutes.', 'xt-framework' ), array( 'status' => 429 ) );
		}

		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );

		if ( $service ) {

			$error = Service::send_test( $this->services->plugin()->slug(), $definition, $user->user_email, $this->preview_args( $definition ) );

			return '' === $error ? array(
				'sent' => true,
				'to'   => self::mask( $user->user_email ),
			) : new \WP_Error(
				'xtfw_mail_failed',
				/* translators: %s: mailer error. */
				sprintf( __( 'The test email could not be sent: %s', 'xt-framework' ), $error ),
				array( 'status' => 500 )
			);
		}

		$email->setup_locale();
		$email->prepare( $user->user_email, $this->preview_args( $email->definition ) );

		$failure = '';
		$catch   = function ( $error ) use ( &$failure ) {
			$failure = is_wp_error( $error ) ? $error->get_error_message() : '';
		};

		add_action( 'wp_mail_failed', $catch );

		// A test goes out even when the email is turned off in WooCommerce, to the current user for admin emails too.
		$email->tracking = null;
		$sent            = (bool) $email->send( $user->user_email, $email->get_subject(), $email->get_content(), $email->get_headers(), array() );

		remove_action( 'wp_mail_failed', $catch );
		$email->restore_locale();

		if ( ! $sent ) {
			return new \WP_Error(
				'xtfw_mail_failed',
				'' !== $failure
					/* translators: %s: mailer error. */
					? sprintf( __( 'The test email could not be sent: %s', 'xt-framework' ), $failure )
					: __( 'The test email could not be sent. Check the site\'s mail settings.', 'xt-framework' ),
				array( 'status' => 500 )
			);
		}

		return array(
			'sent' => true,
			'to'   => self::mask( $user->user_email ),
		);
	}

	/**
	 * Mask an address for display: `a***@example.com`.
	 *
	 * @param string $address Address.
	 * @return string
	 */
	public static function mask( $address ) {

		$address = (string) $address;
		$at      = strrpos( $address, '@' );

		if ( false === $at || 0 === $at ) {
			return '***';
		}

		return substr( $address, 0, 1 ) . '***' . substr( $address, $at );
	}
}
