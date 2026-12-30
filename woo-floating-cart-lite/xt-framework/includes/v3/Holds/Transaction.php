<?php
/**
 * One database transaction with retries.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Holds;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs work in a transaction, all or nothing. A WP_Error from the work undoes everything.
 *
 * A deadlock or lock timeout starts it over, so the work must be safe to repeat. When a transaction
 * is already open (another plugin's, or this one's own) it works inside it through a savepoint: a
 * plain START TRANSACTION would commit what the other one had not finished. A deadlock then ends the
 * whole outer transaction, so there it is reported (`busy`), not retried.
 *
 * WordPress writes every failed query in the PHP log. A deadlock that is tried again is not a failure, so it
 * stays out (Error_Log); the last try, and every other error, is logged as always.
 */
class Transaction {

	/**
	 * Run work.
	 *
	 * @param object   $db       wpdb or alike.
	 * @param callable $work     Returns the result, or a WP_Error to undo. Code `failed` means the database failed (data `retry`: it may
	 *                           work next time, though the last query no longer says so). Gets true when it runs inside somebody else's transaction.
	 * @param int      $attempts Retries after a deadlock.
	 * @param float    $until    No new try after this moment (`microtime( true )`; 0 = no such limit).
	 * @return mixed|\WP_Error The result; `busy` when it stayed locked, `failed` for another database error.
	 * @throws \Throwable What the work threw, after undoing it.
	 */
	public static function run( $db, $work, $attempts = 3, $until = 0.0 ) {

		$nested = self::is_open( $db );
		$tries  = $nested ? 0 : max( 0, (int) $attempts );

		for ( $try = 0; ; $try++ ) {

			if ( ! $nested ) {
				$db->query( 'START TRANSACTION' );
			}

			$db->query( 'SAVEPOINT xtfw_work' );

			$caught = null;
			$log    = $try < $tries ? Error_Log::watch( $db ) : null;

			try {
				$result = call_user_func( $work, $nested );
			} catch ( \Throwable $e ) {
				$caught = $e;
				$result = new \WP_Error( 'failed', $e->getMessage() );
			}

			$retry = ! $caught && is_wp_error( $result ) && 'failed' === $result->get_error_code() && ( self::must_retry( $db ) || self::asks_again( $result ) );

			if ( $log ) {
				$log->close( $retry );
			}

			if ( ! is_wp_error( $result ) ) {

				// Fails when the connection was lost and opened again half-way: the work is not whole then.
				if ( false !== self::quietly( $db, 'RELEASE SAVEPOINT xtfw_work' ) && ( $nested || false !== $db->query( 'COMMIT' ) ) ) {
					return $result;
				}

				$result = new \WP_Error( 'failed', (string) $db->last_error );
			}

			if ( $nested ) {
				self::quietly( $db, 'ROLLBACK TO SAVEPOINT xtfw_work' );
			} else {
				$db->query( 'ROLLBACK' );
			}

			if ( $caught ) {
				throw $caught;
			}

			if ( ! $retry ) {
				return $result;
			}

			if ( $try >= $tries || ( $until > 0 && microtime( true ) >= $until ) ) {
				return new \WP_Error( 'busy', '' );
			}

			// 5 to 25 ms, then longer: the others get their turn.
			usleep( random_int( 5000, 25000 ) * ( $try + 1 ) );
		}
	}

	/**
	 * Does the work itself say that another try may succeed.
	 *
	 * @param \WP_Error $error Error.
	 * @return bool
	 */
	protected static function asks_again( $error ) {
		$data = $error->get_error_data();
		return is_array( $data ) && ! empty( $data['retry'] );
	}

	/**
	 * Did the last query fail on a deadlock (1213), a lock timeout (1205), or a row that changed since this
	 * transaction first looked (1020: MariaDB 11.6 and later, which ends the transaction as a deadlock does).
	 *
	 * @param object $db wpdb or alike.
	 * @return bool
	 */
	public static function must_retry( $db ) {

		$error = (string) $db->last_error;

		if ( '' === $error ) {
			return false;
		}

		$link = isset( $db->dbh ) ? $db->dbh : null;

		if ( $link instanceof \mysqli && in_array( mysqli_errno( $link ), array( 1020, 1205, 1213 ), true ) ) { // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_errno -- wpdb does not expose the number; its text may be translated.
			return true;
		}

		return false !== stripos( $error, 'deadlock' ) || false !== stripos( $error, 'lock wait timeout' ) || false !== stripos( $error, 'record has changed since last read' );
	}

	/**
	 * Is a transaction open on this connection. A savepoint only lasts inside one, so going back to
	 * it fails outside.
	 *
	 * @param object $db wpdb or alike.
	 * @return bool
	 */
	public static function is_open( $db ) {
		self::quietly( $db, 'SAVEPOINT xtfw_probe' );
		return false !== self::quietly( $db, 'ROLLBACK TO SAVEPOINT xtfw_probe' );
	}

	/**
	 * A query that may fail, without a line in the error log.
	 *
	 * @param object $db  wpdb or alike.
	 * @param string $sql SQL.
	 * @return int|bool
	 */
	protected static function quietly( $db, $sql ) {

		if ( ! method_exists( $db, 'suppress_errors' ) ) {
			return $db->query( $sql );
		}

		$was    = $db->suppress_errors( true );
		$result = $db->query( $sql );
		$db->suppress_errors( $was );

		return $result;
	}
}
