<?php
/**
 * Logging through the WooCommerce logger.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Writes problems to WooCommerce > Status > Logs (source bwcf) and keeps the
 * last messages for the Diagnostics tab.
 */
class Log {

	public const OPTION = 'bwcf_last_errors';

	/**
	 * Logs an error.
	 *
	 * @param string $message Message.
	 */
	public static function error( string $message ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error( $message, array( 'source' => 'bwcf' ) );
		}
		$last = get_option( self::OPTION, array() );
		$last = is_array( $last ) ? $last : array();
		array_unshift(
			$last,
			array(
				'time'    => time(),
				'message' => substr( $message, 0, 500 ),
			)
		);
		update_option( self::OPTION, array_slice( $last, 0, 10 ), false );
	}

	/**
	 * Recent errors.
	 *
	 * @return array<int, array{time: int, message: string}>
	 */
	public static function recent(): array {
		$last = get_option( self::OPTION, array() );
		return is_array( $last ) ? $last : array();
	}
}
