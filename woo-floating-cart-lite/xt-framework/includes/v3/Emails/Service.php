<?php
/**
 * Service mail.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Emails;

use XTFW\Core\Framework;
use XTFW\I18n\Translator;
use XTFW\Jobs\Scheduler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mail that somebody asked for or paid for: a ticket, a receipt, a change of time. It always goes out,
 * whatever the person did with marketing mail, and works without WooCommerce: wp_mail() with the
 * framework's own light layout. News and offers never belong here; they go through Mailer.
 *
 *     // Declared: emails[] => array( 'id' => 'receipt', 'kind' => 'service', 'template' => …, 'attachments' => array( $this, 'files' ), 'on_result' => array( $this, 'log' ) )
 *     XTFW\Emails\Service::send( 'my-plugin', 'receipt', $address, array( 'thing_id' => 7 ), array( 'ref' => 'order:7' ) );
 *
 * The template prints the content only (`$email_heading`, `$plain_text` and the arguments are its
 * variables); layout, colours, header and footer are added here. A send that fails is tried again after 1, 5
 * and 30 minutes, 2 and 8 hours. Files are made when the mail goes out, not when it is queued.
 */
class Service {

	/**
	 * Job.
	 */
	const HOOK = 'xtfw_service_mail';

	/**
	 * Seconds before each new try.
	 */
	const WAITS = array( 60, 300, 1800, 7200, 28800 );

	/**
	 * Most bytes of a queued mail: Action Scheduler stores no more than 8,000.
	 */
	const MOST = 7500;

	/**
	 * Is a declaration one of service mail.
	 *
	 * @param array $definition Declaration.
	 * @return bool
	 */
	public static function is_service( array $definition ) {
		return isset( $definition['kind'] ) && 'service' === $definition['kind'];
	}

	/**
	 * Send, or queue.
	 *
	 * @param string          $plugin   Plugin slug.
	 * @param string          $email_id Email id, as declared.
	 * @param string|string[] $to       Addresses; each gets a mail of its own.
	 * @param array           $args     Template arguments: ids and scalars.
	 * @param array           $opts     {
	 *     All optional.
	 *
	 *     @type bool     $now         Try at once, in this request; later tries go through the queue. Default false.
	 *     @type int      $when        Unix time to send at.
	 *     @type string   $ref         Your own reference, given back with the result.
	 *     @type string   $subject     Instead of the declared subject; `{key}` placeholders work.
	 *     @type string   $heading     Instead of the declared heading.
	 *     @type string   $locale      Language of the recipient. Default: that of the page, or of the site from the admin.
	 *     @type string   $reply_to    `a@b.c` or `Name <a@b.c>`.
	 *     @type string[] $attachments Paths of files that will still be there when the mail goes out.
	 *     @type int      $attempts    Tries, 1 to 6. Default 6.
	 * }
	 * @return array[]|\WP_Error Results, see result(); `status` is `queued` for what waits.
	 */
	public static function send( $plugin, $email_id, $to, array $args = array(), array $opts = array() ) {

		$definition = self::definition( $plugin, $email_id );

		if ( is_wp_error( $definition ) ) {
			return $definition;
		}

		$out  = array();
		$seen = array();

		foreach ( (array) $to as $address ) {

			$address = is_string( $address ) ? trim( $address ) : '';

			if ( ! is_email( $address ) || isset( $seen[ strtolower( $address ) ] ) ) {
				continue;
			}

			$seen[ strtolower( $address ) ] = true;

			$payload = array(
				'plugin'   => (string) $plugin,
				'email'    => (string) $email_id,
				'to'       => $address,
				'args'     => $args,
				'ref'      => isset( $opts['ref'] ) ? (string) $opts['ref'] : '',
				'locale'   => ! empty( $opts['locale'] ) ? (string) $opts['locale'] : ( is_admin() ? get_locale() : determine_locale() ),
				'attempt'  => 1,
				'attempts' => isset( $opts['attempts'] ) ? min( count( self::WAITS ) + 1, max( 1, (int) $opts['attempts'] ) ) : count( self::WAITS ) + 1,
			);

			foreach ( array( 'subject', 'heading', 'reply_to' ) as $key ) {
				if ( isset( $opts[ $key ] ) && '' !== (string) $opts[ $key ] ) {
					$payload[ $key ] = (string) $opts[ $key ];
				}
			}

			if ( ! empty( $opts['attachments'] ) ) {
				$payload['files'] = array_values( array_filter( array_map( 'strval', (array) $opts['attachments'] ) ) );
			}

			if ( strlen( (string) wp_json_encode( $payload ) ) > self::MOST ) {
				return new \WP_Error( 'xtfw_mail_too_large', __( 'The email has too many arguments. Pass ids.', 'xt-framework' ), array( 'status' => 400 ) );
			}

			if ( ! empty( $opts['now'] ) ) {
				$out[] = self::run( $payload );
				continue;
			}

			$when  = ! empty( $opts['when'] ) ? max( time(), (int) $opts['when'] ) : 0;
			$ok    = $when ? Scheduler::schedule( $plugin, self::HOOK, array( $payload ), $when ) : Scheduler::enqueue( $plugin, self::HOOK, array( $payload ) );
			$out[] = $ok ? self::result( $payload, 'queued' ) : self::finish( $payload, $definition, __( 'The email could not be queued.', 'xt-framework' ), false );
		}

		return $out ? $out : new \WP_Error( 'xtfw_no_address', __( 'No valid email address.', 'xt-framework' ), array( 'status' => 400 ) );
	}

	/**
	 * Job: one try.
	 *
	 * @param array $payload Made by send().
	 * @return array|null Result.
	 */
	public static function run( $payload ) {

		if ( ! is_array( $payload ) || empty( $payload['plugin'] ) || empty( $payload['email'] ) || empty( $payload['to'] ) ) {
			return null;
		}

		$payload += array(
			'args'     => array(),
			'ref'      => '',
			'locale'   => '',
			'attempt'  => 1,
			'attempts' => 1,
		);

		$definition = self::definition( $payload['plugin'], $payload['email'] );

		if ( is_wp_error( $definition ) ) {
			// The plugin was turned off, or its licence ended, since it was queued.
			return self::finish( $payload, array(), $definition->get_error_message(), false );
		}

		return self::finish( $payload, $definition, self::deliver( $payload, $definition ) );
	}

	/**
	 * Send a test, without a new try, a log or a result.
	 *
	 * @param string $plugin     Plugin slug.
	 * @param array  $definition Declaration.
	 * @param string $to         Address.
	 * @param array  $args       Sample arguments.
	 * @return string Error, or ''.
	 */
	public static function send_test( $plugin, array $definition, $to, array $args ) {
		return self::deliver(
			array(
				'plugin' => $plugin,
				'email'  => $definition['id'],
				'to'     => $to,
				'args'   => $args,
				'ref'    => 'test',
				'locale' => '',
			),
			$definition
		);
	}

	/**
	 * Subject, heading and HTML.
	 *
	 * @param string $plugin     Plugin slug.
	 * @param array  $definition Declaration.
	 * @param array  $args       Arguments.
	 * @param array  $payload    `subject`, `heading` in place of the declared ones.
	 * @return array `subject`, `heading`, `html`, `plain`.
	 */
	public static function render( $plugin, array $definition, array $args, array $payload = array() ) {

		$args    = Args::hydrate( $args );
		$keys    = array_merge( array( '{site_title}' => self::site_name() ), Args::placeholders( $args ) );
		$subject = self::one_line( strtr( isset( $payload['subject'] ) ? $payload['subject'] : (string) $definition['subject'], $keys ) );
		$heading = self::one_line( strtr( isset( $payload['heading'] ) ? $payload['heading'] : (string) $definition['heading'], $keys ) );
		$vars    = array_merge(
			$args,
			array(
				'email_heading' => $heading,
				'sent_to_admin' => 'admin' === $definition['recipient'],
				'email'         => $definition,
			)
		);
		$body    = self::template( $plugin, $definition, $vars, false );
		$plain   = self::template( $plugin, $definition, $vars, true );

		return array(
			'subject' => '' !== $subject ? $subject : self::one_line( (string) $definition['title'] ),
			'heading' => $heading,
			'html'    => self::layout( $plugin, $definition, $heading, $body ),
			'plain'   => trim( '' !== $plain ? $plain : ( '' !== $heading ? $heading . "\n\n" : '' ) . self::to_plain( $body ) ),
		);
	}

	/**
	 * The declaration of a service email that may be sent now.
	 *
	 * @param string $plugin   Plugin slug.
	 * @param string $email_id Email id.
	 * @return array|\WP_Error
	 */
	protected static function definition( $plugin, $email_id ) {

		$services   = Framework::services( $plugin );
		$definition = $services ? $services->schema()->email( (string) $email_id ) : null;

		if ( ! $definition || ! self::is_service( $definition ) ) {
			return new \WP_Error( 'xtfw_unknown_email', __( 'Unknown email.', 'xt-framework' ), array( 'status' => 404 ) );
		}

		if ( 'pro' === $definition['tier'] && ! $services->gate()->is_pro() ) {
			$locked = \XTFW\Access\Gate::lock_error( 'email' );
			if ( $locked ) {
				return $locked;
			}
		}

		return $definition;
	}

	/**
	 * Render and hand to wp_mail().
	 *
	 * @param array $payload    Mail.
	 * @param array $definition Declaration.
	 * @return string Error, or ''.
	 */
	protected static function deliver( array $payload, array $definition ) {

		$switched = '' !== $payload['locale'] && function_exists( 'switch_to_locale' ) && switch_to_locale( $payload['locale'] );
		$folder   = '';
		$error    = '';
		$plain    = '';
		$sent     = false;

		$catch = function ( $failure ) use ( &$error ) {
			$error = is_wp_error( $failure ) ? $failure->get_error_message() : '';
		};
		$text  = function ( $mailer ) use ( &$plain ) {
			$mailer->AltBody = $plain; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer.
		};
		$name  = function ( $from ) {
			return 'WordPress' === $from ? self::site_name() : $from;
		};

		// The plugin's texts in the language of the recipient, also from the admin, cron and WP-CLI.
		Translator::push( true );

		try {

			list( $files, $folder ) = self::files( $payload, $definition );

			$mail  = self::render( $payload['plugin'], $definition, $payload['args'], $payload );
			$plain = $mail['plain'];

			add_action( 'wp_mail_failed', $catch );
			add_action( 'phpmailer_init', $text );
			add_filter( 'wp_mail_from_name', $name, 5 );

			$sent = (bool) wp_mail( $payload['to'], $mail['subject'], $mail['html'], self::headers( $payload ), $files );

		} catch ( \Throwable $problem ) { // A template or a file that fails must not lose the mail: it is tried again.
			$error = html_entity_decode( $problem->getMessage(), ENT_QUOTES, 'UTF-8' );
		} finally {

			Translator::pop();
			remove_action( 'wp_mail_failed', $catch );
			remove_action( 'phpmailer_init', $text );
			remove_filter( 'wp_mail_from_name', $name, 5 );
			self::clear( $folder );

			if ( $switched ) {
				restore_previous_locale();
			}
		}

		if ( $sent ) {
			return '';
		}

		return '' !== $error ? $error : __( 'The mail server did not take the email.', 'xt-framework' );
	}

	/**
	 * Headers.
	 *
	 * @param array $payload Mail.
	 * @return string[]
	 */
	protected static function headers( array $payload ) {

		$out  = array( 'Content-Type: text/html; charset=UTF-8', 'Auto-Submitted: auto-generated' );
		$from = (string) get_option( 'woocommerce_email_from_address', '' );

		// A shop has set its sender in WooCommerce; use the same one.
		if ( class_exists( 'WooCommerce' ) && is_email( $from ) ) {
			$name  = self::one_line( (string) get_option( 'woocommerce_email_from_name', '' ) );
			$out[] = 'From: ' . str_replace( array( '<', '>', '"' ), '', '' !== $name ? $name : self::site_name() ) . ' <' . $from . '>';
		}

		if ( ! empty( $payload['reply_to'] ) ) {

			$name = '';
			$mail = trim( preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $payload['reply_to'] ) );

			if ( preg_match( '/^(.*)<([^<>]+)>$/', $mail, $parts ) ) {
				$name = trim( str_replace( array( '"', ',', ';' ), '', $parts[1] ) );
				$mail = trim( $parts[2] );
			}

			if ( is_email( $mail ) ) {
				$out[] = 'Reply-To: ' . ( '' !== $name ? $name . ' <' . $mail . '>' : $mail );
			}
		}

		return $out;
	}

	/**
	 * Files of a mail. Content given as data is written to a private folder for the time of the send.
	 *
	 * @param array $payload    Mail.
	 * @param array $definition Declaration: `attachments( $args, $payload )` answers paths, or arrays with `name` and `data` or `path`.
	 * @return array Paths, folder.
	 * @throws \RuntimeException When a file cannot be made: the mail waits for the next try.
	 */
	protected static function files( array $payload, array $definition ) {

		$list = isset( $payload['files'] ) ? $payload['files'] : array();

		if ( ! empty( $definition['attachments'] ) && is_callable( $definition['attachments'] ) ) {

			$made = call_user_func( $definition['attachments'], $payload['args'], $payload );

			if ( is_wp_error( $made ) ) {
				throw new \RuntimeException( esc_html( $made->get_error_message() ) );
			}

			$list = array_merge( $list, is_array( $made ) ? array_values( $made ) : array() );
		}

		$folder = '';
		$paths  = array();

		foreach ( $list as $n => $file ) {

			$file = is_array( $file ) ? $file : array( 'path' => (string) $file );
			$path = isset( $file['path'] ) ? (string) $file['path'] : '';
			$data = isset( $file['data'] ) ? (string) $file['data'] : null;
			$name = isset( $file['name'] ) ? sanitize_file_name( $file['name'] ) : '';

			if ( null === $data && ( false !== strpos( $path, '://' ) || ! is_file( $path ) || ! is_readable( $path ) ) ) {
				self::clear( $folder );
				/* translators: %s: file name. */
				throw new \RuntimeException( esc_html( sprintf( __( 'The attachment %s is missing.', 'xt-framework' ), basename( $path ) ) ) );
			}

			if ( null === $data && ( '' === $name || basename( $path ) === $name ) ) {
				$paths[] = $path;
				continue;
			}

			if ( '' === $folder ) {
				$folder = trailingslashit( get_temp_dir() ) . 'xtfw-mail-' . bin2hex( random_bytes( 12 ) );
				if ( ! mkdir( $folder, 0700 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- A private folder in the system's temporary one.
					throw new \RuntimeException( esc_html__( 'The attachments could not be written.', 'xt-framework' ) );
				}
			}

			$name = '' !== $name ? $name : 'file-' . ( $n + 1 );
			$to   = $folder . '/' . ( is_file( $folder . '/' . $name ) ? ( $n + 1 ) . '-' : '' ) . $name;
			$ok   = null !== $data ? file_put_contents( $to, $data ) === strlen( $data ) : copy( $path, $to ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- As above.

			if ( ! $ok ) {
				self::clear( $folder );
				throw new \RuntimeException( esc_html__( 'The attachments could not be written.', 'xt-framework' ) );
			}

			$paths[] = $to;
		}

		return array( $paths, $folder );
	}

	/**
	 * Remove the folder of a send.
	 *
	 * @param string $folder Folder made by files(), or ''.
	 */
	protected static function clear( $folder ) {

		if ( '' === $folder || ! is_dir( $folder ) ) {
			return;
		}

		foreach ( (array) glob( $folder . '/*' ) as $file ) {
			wp_delete_file( $file );
		}

		rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Our own temporary folder.
	}

	/**
	 * After a try: queue the next one, tell the plugin.
	 *
	 * @param array  $payload    Mail.
	 * @param array  $definition Declaration.
	 * @param string $error      Error, or ''.
	 * @param bool   $again      May it be tried again.
	 * @return array Result.
	 */
	protected static function finish( array $payload, array $definition, $error, $again = true ) {

		$status = '' === $error ? 'sent' : 'failed';
		$next   = 0;
		$tries  = (int) $payload['attempt'];

		if ( 'failed' === $status && $again && $tries < (int) $payload['attempts'] && isset( self::WAITS[ $tries - 1 ] ) ) {

			$next             = time() + self::WAITS[ $tries - 1 ];
			$later            = $payload;
			$later['attempt'] = $tries + 1;

			if ( Scheduler::schedule( $payload['plugin'], self::HOOK, array( $later ), $next ) ) {
				$status = 'retry';
			} else {
				$next = 0;
			}
		}

		$result = self::result( $payload, $status, $error, $next );

		if ( ! empty( $definition['on_result'] ) && is_callable( $definition['on_result'] ) ) {
			call_user_func( $definition['on_result'], $result );
		}

		/**
		 * A service mail was sent, will be tried again, or has failed for good.
		 *
		 * @param array $result See Service::result().
		 */
		do_action( 'xtfw_service_mail_result', $result );

		return $result;
	}

	/**
	 * A result.
	 *
	 * @param array  $payload Mail.
	 * @param string $status  `queued`, `sent`, `retry` or `failed`.
	 * @param string $error   Error.
	 * @param int    $next    Unix time of the next try.
	 * @return array `plugin`, `email`, `to`, `ref`, `args`, `status`, `attempt`, `error`, `next`.
	 */
	protected static function result( array $payload, $status, $error = '', $next = 0 ) {
		return array(
			'plugin'  => $payload['plugin'],
			'email'   => $payload['email'],
			'to'      => $payload['to'],
			'ref'     => $payload['ref'],
			'args'    => $payload['args'],
			'status'  => $status,
			'attempt' => (int) $payload['attempt'],
			'error'   => $error,
			'next'    => $next,
		);
	}

	/**
	 * Render a template: the theme's, then the plugin's.
	 *
	 * @param string $plugin     Plugin slug.
	 * @param array  $definition Declaration.
	 * @param array  $vars       Variables.
	 * @param bool   $plain      Plain text.
	 * @return string
	 */
	protected static function template( $plugin, array $definition, array $vars, $plain ) {

		$file = (string) $definition[ $plain ? 'template_plain' : 'template' ];

		if ( '' === $file ) {
			return '';
		}

		$theme = function_exists( 'locate_template' ) ? locate_template( array( $plugin . '/emails/' . ( $plain ? 'plain/' : '' ) . basename( $file ) ) ) : '';
		$file  = $theme ? $theme : $file;

		if ( ! is_readable( $file ) ) {
			return '';
		}

		$vars['plain_text'] = $plain;

		$level = ob_get_level();
		ob_start();

		try {
			( function ( $xtfw_email_template_file, $xtfw_email_template_vars ) {
				extract( (array) $xtfw_email_template_vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Template variables, as wc_get_template(); EXTR_SKIP keeps the path.
				include $xtfw_email_template_file;
			} )( $file, $vars );

			return (string) ob_get_contents();
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
	}

	/**
	 * The light layout around the content.
	 *
	 * @param string $plugin     Plugin slug.
	 * @param array  $definition Declaration.
	 * @param string $heading    Heading.
	 * @param string $body       Content, safe HTML.
	 * @return string
	 */
	protected static function layout( $plugin, array $definition, $heading, $body ) {

		$shop  = class_exists( 'WooCommerce' );
		$color = function ( $option, $fallback ) use ( $shop ) {
			$value = $shop ? (string) get_option( $option, '' ) : '';
			return preg_match( '/^#[0-9a-f]{6}$/i', $value ) ? $value : $fallback;
		};

		/**
		 * Look of service mail.
		 *
		 * @param array  $brand  `accent`, `page`, `card`, `text` (colours), `logo` (address of a picture), `name`, `url`, `footer` (plain text).
		 * @param string $plugin Plugin slug.
		 * @param string $email  Email id.
		 */
		$brand = apply_filters(
			'xtfw_service_mail_brand',
			array(
				'accent' => $color( 'woocommerce_email_base_color', '#18181b' ),
				'page'   => $color( 'woocommerce_email_background_color', '#f4f4f5' ),
				'card'   => $color( 'woocommerce_email_body_background_color', '#ffffff' ),
				'text'   => $color( 'woocommerce_email_text_color', '#27272a' ),
				'logo'   => $shop ? (string) get_option( 'woocommerce_email_header_image', '' ) : '',
				'name'   => self::site_name(),
				'url'    => home_url( '/' ),
				'footer' => '',
			),
			$plugin,
			$definition['id']
		);

		$rtl    = is_rtl();
		$start  = $rtl ? 'right' : 'left';
		$font   = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
		$head   = '' !== $brand['logo']
			? '<img src="' . esc_url( $brand['logo'] ) . '" alt="' . esc_attr( $brand['name'] ) . '" style="display:block;max-width:200px;max-height:64px;height:auto;border:0">'
			: '<span style="font-size:16px;font-weight:600;color:' . esc_attr( $brand['text'] ) . '">' . esc_html( $brand['name'] ) . '</span>';
		$footer = ( '' !== $brand['footer'] ? esc_html( $brand['footer'] ) . '<br>' : '' ) . '<a href="' . esc_url( $brand['url'] ) . '" style="color:#71717a">' . esc_html( $brand['name'] ) . '</a>';

		$html = '<!DOCTYPE html><html lang="' . esc_attr( str_replace( '_', '-', get_locale() ) ) . '"' . ( $rtl ? ' dir="rtl"' : '' ) . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $heading ) . '</title>'
			. '<style>body{margin:0}.xt a{color:' . esc_attr( $brand['accent'] ) . '}.xt p{margin:0 0 16px}.xt h2,.xt h3{margin:24px 0 8px;line-height:1.3}.xt table{border-collapse:collapse}.xt img{max-width:100%;height:auto}'
			. '.xt a.button{display:inline-block;padding:12px 20px;border-radius:8px;background:' . esc_attr( $brand['accent'] ) . ';color:#fff;text-decoration:none;font-weight:600}@media(max-width:480px){.xt-card{padding:20px!important}}</style></head>'
			. '<body style="margin:0;padding:0;background:' . esc_attr( $brand['page'] ) . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . esc_attr( $brand['page'] ) . '"><tr><td align="center" style="padding:24px 12px">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px"><tr><td align="' . $start . '" style="padding:0 8px 16px;font-family:' . esc_attr( $font ) . '">' . $head . '</td></tr>'
			. '<tr><td class="xt xt-card" align="' . $start . '" style="padding:32px;border-radius:12px;background:' . esc_attr( $brand['card'] ) . ';font-family:' . esc_attr( $font ) . ';font-size:16px;line-height:1.55;color:' . esc_attr( $brand['text'] ) . '">'
			. ( '' !== $heading ? '<h1 style="margin:0 0 16px;font-size:24px;line-height:1.25;font-weight:700">' . esc_html( $heading ) . '</h1>' : '' ) . $body . '</td></tr>'
			. '<tr><td align="center" style="padding:16px 8px;font-family:' . esc_attr( $font ) . ';font-size:13px;line-height:1.5;color:#71717a">' . $footer . '</td></tr></table></td></tr></table></body></html>';

		/**
		 * HTML of a service mail, to put the content in a layout of your own.
		 *
		 * @param string $html    Whole document.
		 * @param string $body    Content alone.
		 * @param string $heading Heading.
		 * @param string $plugin  Plugin slug.
		 * @param string $email   Email id.
		 */
		return (string) apply_filters( 'xtfw_service_mail_html', $html, $body, $heading, $plugin, $definition['id'] );
	}

	/**
	 * Plain text of an HTML content, with the addresses of its links.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	protected static function to_plain( $html ) {

		$html = preg_replace( '#<(style|script)\b.*?</\1>#is', '', $html );
		$html = preg_replace( '/\s+/u', ' ', $html );
		$html = preg_replace_callback(
			'#<a\b[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
			function ( $m ) {
				$text = trim( wp_strip_all_tags( $m[3] ) );
				return '' === $text || $text === $m[2] ? $m[2] : $text . ' (' . $m[2] . ')';
			},
			$html
		);
		$html = preg_replace( '#<br\s*/?>|</(p|div|tr|h[1-6]|table)>#i', "$0\n", $html );
		$html = preg_replace( '#</(td|th)>#i', '$0 ', $html );
		$html = preg_replace( '#<li\b#i', '- $0', $html );
		$html = preg_replace( '#</li>#i', "$0\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );

		return trim( preg_replace( array( '/[ \t]*\n[ \t]*/', "/\n{3,}/" ), array( "\n", "\n\n" ), $text ) );
	}

	/**
	 * Name of the site, plain text.
	 *
	 * @return string
	 */
	protected static function site_name() {
		return html_entity_decode( (string) get_option( 'blogname', '' ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Text on one line: no header can be added through it.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	protected static function one_line( $text ) {
		return trim( preg_replace( '/[\x00-\x1F\x7F]+/', ' ', wp_strip_all_tags( (string) $text ) ) );
	}
}
