<?php
/**
 * Background sending.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Emails;

use XTFW\Core\Framework;
use XTFW\Jobs\Scheduler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queues a declared email for many recipients: unsubscribed and invalid addresses are dropped,
 * duplicates removed, and the rest sent by the `xtfw_send_email` job in batches of 50 (Action
 * Scheduler group `xtfw-{plugin}`, WP-Cron without it).
 *
 *     XTFW\Emails\Mailer::queue( 'xt-wishlist', 'back_in_stock', $addresses, array( 'product_id' => 42 ) );
 *
 * Arguments go through the job queue, so pass ids (`product_id`, `order_id`, `user_id`), not objects.
 */
class Mailer {

	const BATCH = 50;

	const HOOK = 'xtfw_send_email';

	/**
	 * Valid, unsubscribed-filtered, de-duplicated recipients in batches.
	 *
	 * @param string   $plugin     Plugin slug.
	 * @param string[] $recipients Addresses.
	 * @param int      $size       Batch size.
	 * @return array[] Batches of addresses.
	 */
	public static function batches( $plugin, array $recipients, $size = self::BATCH ) {

		$seen = array();
		$list = array();

		foreach ( $recipients as $address ) {

			if ( ! is_string( $address ) || ! is_email( trim( $address ) ) ) {
				continue;
			}

			$address = trim( $address );
			$key     = strtolower( $address );

			if ( isset( $seen[ $key ] ) || Unsubscribe::is_suppressed( $plugin, $address ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$list[]       = $address;
		}

		return $list ? array_chunk( $list, max( 1, (int) $size ) ) : array();
	}

	/**
	 * Queue an email.
	 *
	 * @param string   $plugin     Plugin slug.
	 * @param string   $email_id   Email id (as declared).
	 * @param string[] $recipients Addresses.
	 * @param array    $args       Template arguments (ids and scalars).
	 * @return int|\WP_Error Number of recipients queued.
	 */
	public static function queue( $plugin, $email_id, array $recipients, array $args = array() ) {

		$check = self::check( $plugin, $email_id );

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$count = 0;

		foreach ( self::batches( $plugin, $recipients ) as $batch ) {
			Scheduler::enqueue(
				$plugin,
				self::HOOK,
				array(
					array(
						'plugin'     => (string) $plugin,
						'email'      => (string) $email_id,
						'recipients' => $batch,
						'args'       => $args,
					),
				)
			);
			$count += count( $batch );
		}

		return $count;
	}

	/**
	 * Can the plugin send this email (declared, WooCommerce loaded, licensed for Pro emails).
	 *
	 * @param string $plugin   Plugin slug.
	 * @param string $email_id Email id.
	 * @return true|\WP_Error
	 */
	public static function check( $plugin, $email_id ) {

		$services = Framework::services( $plugin );
		$email    = $services ? $services->schema()->email( (string) $email_id ) : null;

		if ( ! $email ) {
			return new \WP_Error( 'xtfw_unknown_email', __( 'Unknown email.', 'xt-framework' ), array( 'status' => 404 ) );
		}

		if ( Service::is_service( $email ) ) {
			return new \WP_Error( 'xtfw_service_email', __( 'This is a service email.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		if ( 'pro' === $email['tier'] && ! $services->gate()->is_pro() ) {
			$locked = \XTFW\Access\Gate::lock_error( 'email' );
			if ( $locked ) {
				return $locked;
			}
		}

		if ( ! class_exists( 'WC_Email' ) ) {
			return new \WP_Error( 'xtfw_no_woocommerce', __( 'Emails need WooCommerce.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		return true;
	}

	/**
	 * The registered WooCommerce email object.
	 *
	 * @param string $plugin   Plugin slug.
	 * @param string $email_id Email id.
	 * @return Email|null
	 */
	public static function email( $plugin, $email_id ) {

		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		$emails = WC()->mailer()->get_emails();
		$key    = Email::wc_id( $plugin, $email_id );

		if ( isset( $emails[ $key ] ) && $emails[ $key ] instanceof Email ) {
			return $emails[ $key ];
		}

		// Not registered in this request (e.g. the licence was activated after WooCommerce built its list).
		$services   = Framework::services( $plugin );
		$definition = $services ? $services->schema()->email( (string) $email_id ) : null;

		return $definition && class_exists( 'WC_Email' ) ? new Email( $definition, $plugin ) : null;
	}

	/**
	 * Job: send one batch (`xtfw_send_email`).
	 *
	 * @param array $payload plugin, email, recipients, args.
	 * @return int Sent.
	 */
	public static function send_batch( $payload ) {

		if ( ! is_array( $payload ) || empty( $payload['plugin'] ) || empty( $payload['email'] ) ) {
			return 0;
		}

		if ( true !== self::check( $payload['plugin'], $payload['email'] ) ) {
			return 0;
		}

		$email = self::email( $payload['plugin'], $payload['email'] );

		if ( ! $email ) {
			return 0;
		}

		$sent = 0;
		$args = isset( $payload['args'] ) && is_array( $payload['args'] ) ? $payload['args'] : array();

		foreach ( isset( $payload['recipients'] ) ? (array) $payload['recipients'] : array() as $address ) {

			// Unsubscribed since it was queued.
			if ( ! is_string( $address ) || Unsubscribe::is_suppressed( $payload['plugin'], $address ) ) {
				continue;
			}

			if ( $email->trigger( $address, $args ) ) {
				++$sent;
			}
		}

		return $sent;
	}
}
