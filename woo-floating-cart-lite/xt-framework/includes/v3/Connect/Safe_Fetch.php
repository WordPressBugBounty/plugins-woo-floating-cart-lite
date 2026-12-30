<?php
/**
 * Calls to addresses that people type.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Connect;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads an address somebody filled in (a calendar feed, a calendar server) without letting it reach the inside of the
 * server's network: every address of the host is looked up and checked, the connection goes to the address that was checked
 * (a name that changes in between gains nothing), each redirect is checked again, and size and time have a limit.
 */
final class Safe_Fetch {

	/**
	 * Networks that are not the open internet (IANA special-purpose registries).
	 */
	const CLOSED = array(
		'0.0.0.0/8',
		'10.0.0.0/8',
		'100.64.0.0/10',
		'127.0.0.0/8',
		'169.254.0.0/16',
		'172.16.0.0/12',
		'192.0.0.0/24',
		'192.0.2.0/24',
		'192.88.99.0/24',
		'192.168.0.0/16',
		'198.18.0.0/15',
		'198.51.100.0/24',
		'203.0.113.0/24',
		'224.0.0.0/4',
		'240.0.0.0/4',
		'::/96',
		'::ffff:0:0/96',
		'64:ff9b::/96',
		'64:ff9b:1::/48',
		'100::/64',
		'2001::/23',
		'2001:db8::/32',
		'2002::/16',
		'3fff::/20',
		'5f00::/16',
		'fc00::/7',
		'fe80::/10',
		'fec0::/10',
		'ff00::/8',
	);

	/**
	 * Call an address.
	 *
	 * @param string $method Method.
	 * @param string $url    Address: http, https, or webcal.
	 * @param array  $args   `headers`, `body` (text), `max` (bytes, default 5 MB), `time` (seconds, default 20), `hops` (redirects, default 3), `https` (bool: nothing else), `keep` (callable( string $from_host, string $to_host ): bool; may the headers go along to another host? default no), `agent`.
	 * @return array|\WP_Error `code`, `text`, `head` (all, lower case), `url` (the last one). Errors: `bad_address`, `closed_address`, `too_big`, `try_later`.
	 */
	public static function call( $method, $url, array $args = array() ) {
		$max     = isset( $args['max'] ) ? (int) $args['max'] : 5 * 1024 * 1024;
		$until   = microtime( true ) + ( isset( $args['time'] ) ? (int) $args['time'] : 20 );
		$hops    = isset( $args['hops'] ) ? (int) $args['hops'] : 3;
		$headers = isset( $args['headers'] ) ? $args['headers'] : array();
		$url     = self::tidy( $url );
		for ( $hop = 0; $hop <= $hops; $hop++ ) {
			$where = self::check( $url, ! empty( $args['https'] ) );
			if ( is_wp_error( $where ) ) {
				return $where;
			}
			$left = $until - microtime( true );
			if ( $left < 1 ) {
				return Http::later( __( 'The other site takes too long to answer.', 'xt-framework' ) );
			}
			$pin = static function ( $handle ) use ( $where ) {
				if ( $where['ips'] ) {
					// The address that was checked, whatever the name says a moment later.
					curl_setopt( $handle, CURLOPT_RESOLVE, array( $where['host'] . ':' . $where['port'] . ':' . implode( ',', $where['ips'] ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- On WordPress' own handle.
				}
				curl_setopt( $handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- As above.
			};
			add_action( 'http_api_curl', $pin, 99 );
			$answer = wp_remote_request(
				$url,
				array(
					'method'              => $method,
					'timeout'             => $left,
					'redirection'         => 0,
					'headers'             => $headers,
					'body'                => isset( $args['body'] ) ? $args['body'] : null,
					'limit_response_size' => $max + 1,
					'user-agent'          => isset( $args['agent'] ) ? (string) $args['agent'] : 'XT-Plugins',
				)
			);
			remove_action( 'http_api_curl', $pin, 99 );
			if ( is_wp_error( $answer ) ) {
				return Http::later( $answer->get_error_message(), 0, true );
			}
			$code = (int) wp_remote_retrieve_response_code( $answer );
			$text = (string) wp_remote_retrieve_body( $answer );
			if ( strlen( $text ) > $max ) {
				return new \WP_Error( 'too_big', __( 'This file is too big.', 'xt-framework' ), array( 'status' => 400 ) );
			}
			$to = (string) self::first( wp_remote_retrieve_header( $answer, 'location' ) );
			if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) && '' !== $to ) {
				$next = self::absolute( $to, $url );
				$from = $where['host'];
				$goes = strtolower( (string) wp_parse_url( $next, PHP_URL_HOST ) );
				// From https to http is never followed; our name and password stay with the host they are for.
				if ( 'https' === $where['scheme'] && 0 !== stripos( $next, 'https://' ) ) {
					return new \WP_Error( 'bad_address', __( 'This address leads to one that is not secure (https).', 'xt-framework' ), array( 'status' => 400 ) );
				}
				if ( $goes !== $from && ! ( isset( $args['keep'] ) && call_user_func( $args['keep'], $from, $goes ) ) ) {
					$headers = array_diff_key( $headers, array_flip( array( 'Authorization', 'Cookie' ) ) );
				}
				if ( 303 === $code ) {
					$method = 'GET';
					unset( $args['body'] );
				}
				$url = $next;
				continue;
			}
			if ( 429 === $code || $code >= 500 || 0 === $code ) {
				/* translators: %s: number of an error. */
				return Http::later( sprintf( 429 === $code ? __( 'The other site is busy and asks us to wait (error %s).', 'xt-framework' ) : __( 'The other site has a problem right now (error %s).', 'xt-framework' ), $code ), Http::wait( wp_remote_retrieve_header( $answer, 'retry-after' ) ), 429 !== $code );
			}
			$head = wp_remote_retrieve_headers( $answer );
			$head = is_object( $head ) ? $head->getAll() : (array) $head;
			return array(
				'code' => $code,
				'text' => $text,
				'head' => array_map( array( __CLASS__, 'first' ), array_change_key_case( $head ) ),
				'url'  => $url,
			);
		}
		return new \WP_Error( 'bad_address', __( 'This address leads from one page to the next and never to a calendar.', 'xt-framework' ), array( 'status' => 400 ) );
	}

	/**
	 * May we go there?
	 *
	 * @param string $url   Address.
	 * @param bool   $https Only https.
	 * @return array|\WP_Error `scheme`, `host`, `port`, `ips` (empty for a host the site's owner allowed).
	 */
	public static function check( $url, $https = false ) {
		$bits   = wp_parse_url( (string) $url );
		$scheme = isset( $bits['scheme'] ) ? strtolower( $bits['scheme'] ) : '';
		$host   = isset( $bits['host'] ) ? strtolower( trim( $bits['host'], '[]' ) ) : '';
		$port   = isset( $bits['port'] ) ? (int) $bits['port'] : ( 'http' === $scheme ? 80 : 443 );

		/**
		 * Filters hosts on the inside that may be reached all the same, for example a calendar server on the shop's own network.
		 *
		 * @param string[] $hosts `host:port`.
		 */
		$ours = '' !== $host && in_array( $host . ':' . $port, (array) apply_filters( 'xtfw_safe_fetch_hosts', array() ), true );
		if ( '' === $host || ! in_array( $scheme, array( 'http', 'https' ), true ) || isset( $bits['user'] ) || isset( $bits['pass'] ) || preg_match( '/[\x00-\x20\x7f\\\\]/', (string) $url ) ) {
			return new \WP_Error( 'bad_address', __( 'This is not a web address.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		if ( $https && 'https' !== $scheme && ! $ours ) {
			return new \WP_Error( 'bad_address', __( 'The address must start with https://.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		$where = compact( 'scheme', 'host', 'port' ) + array( 'ips' => array() );
		if ( $ours ) {
			return $where;
		}
		$closed = new \WP_Error( 'closed_address', __( 'This address can’t be reached from the internet.', 'xt-framework' ), array( 'status' => 400 ) );
		if ( ! in_array( $port, array( 80, 443 ), true ) && $port < 1024 ) {
			return $closed;
		}
		$ips = self::ips( $host );
		if ( ! $ips ) {
			return Http::later( __( 'We can’t find this address. Check it for typing mistakes.', 'xt-framework' ) );
		}
		foreach ( $ips as $ip ) {
			if ( ! self::open_ip( $ip ) ) {
				return $closed;
			}
		}
		if ( ! function_exists( 'curl_init' ) ) {
			return new \WP_Error( 'bad_address', __( 'Your server misses cURL. Ask your host to turn it on.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		$where['ips'] = array_map(
			static function ( $ip ) {
				return strpos( $ip, ':' ) ? '[' . $ip . ']' : $ip;
			},
			$ips
		);
		return $where;
	}

	/**
	 * Every address of a host.
	 *
	 * @param string $host Host.
	 * @return string[]
	 */
	private static function ips( $host ) {
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}
		// 127.1, 0x7f.1 and the like are names to PHP and addresses to cURL.
		if ( preg_match( '/^[0-9a-fx.]*$/i', $host ) && preg_match( '/(^|\.)(0x[0-9a-f]*|\d+)$/i', $host ) ) {
			return array( '0.0.0.0' );
		}

		/**
		 * Filters the addresses of a host, for a server that looks names up in its own way.
		 *
		 * @param string[]|null $ips  Null = look them up.
		 * @param string        $host Host.
		 */
		$ips = apply_filters( 'xtfw_safe_fetch_ips', null, $host );
		if ( is_array( $ips ) ) {
			return $ips;
		}
		$four = gethostbynamel( $host );
		$ips  = $four ? $four : array();
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A name server that does not answer gives a warning.
		$six = function_exists( 'dns_get_record' ) ? @dns_get_record( $host, DNS_AAAA ) : array();
		foreach ( is_array( $six ) ? $six : array() as $row ) {
			if ( ! empty( $row['ipv6'] ) ) {
				$ips[] = $row['ipv6'];
			}
		}
		return array_values( array_unique( $ips ) );
	}

	/**
	 * Is an IP address on the open internet?
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	public static function open_ip( $ip ) {
		$bytes = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false === $bytes ) {
			return false;
		}
		foreach ( self::CLOSED as $net ) {
			list( $start, $bits ) = explode( '/', $net );
			$start                = inet_pton( $start );
			if ( strlen( $start ) !== strlen( $bytes ) ) {
				continue;
			}
			$whole = intdiv( (int) $bits, 8 );
			$rest  = (int) $bits % 8;
			$mask  = $rest ? 0xff << ( 8 - $rest ) & 0xff : 0;
			if ( substr( $bytes, 0, $whole ) === substr( $start, 0, $whole ) && ( ! $rest || ( ord( $bytes[ $whole ] ) & $mask ) === ( ord( $start[ $whole ] ) & $mask ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * What people paste: spaces around it, webcal.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function tidy( $url ) {
		return (string) preg_replace( '#^webcals?://#i', 'https://', trim( (string) $url ) );
	}

	/**
	 * A whole address out of one that is relative to another.
	 *
	 * @param string $to   Address or path.
	 * @param string $base Where it stood.
	 * @return string
	 */
	public static function absolute( $to, $base ) {
		return class_exists( '\WP_Http' ) ? \WP_Http::make_absolute_url( $to, $base ) : $to;
	}

	/**
	 * One value of a header that may come more than once.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function first( $value ) {
		return (string) ( is_array( $value ) ? reset( $value ) : $value );
	}
}
