<?php
/**
 * PSR-4 autoloader for the plugin classes.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Maps the plugin namespace onto the src directory.
 */
final class Autoloader {

	/**
	 * Registers the autoloader for one namespace prefix.
	 *
	 * @param string $prefix   Namespace prefix with a trailing separator.
	 * @param string $base_dir Directory holding the classes, with a trailing slash.
	 */
	public static function register( string $prefix, string $base_dir ): void {
		spl_autoload_register(
			static function ( string $class_name ) use ( $prefix, $base_dir ): void {
				if ( 0 !== strpos( $class_name, $prefix ) ) {
					return;
				}
				$relative = substr( $class_name, strlen( $prefix ) );
				$file     = $base_dir . str_replace( '\\', '/', $relative ) . '.php';
				if ( is_readable( $file ) ) {
					require_once $file;
				}
			}
		);
	}
}
