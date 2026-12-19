<?php
/**
 * Overridable templates.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Loads templates the same way WooCommerce does.
 *
 * A theme overrides a template by copying it from
 * wp-content/plugins/beziworld-checkout-fields-for-woocommerce/templates/ to
 * wp-content/themes/your-theme/beziworld-checkout-fields-for-woocommerce/
 * and editing the copy. Every admin view and every e-mail is a template.
 */
class Templates {

	/**
	 * Absolute path of a template, theme copy first.
	 *
	 * @param string $name Template path relative to the templates directory.
	 * @return string
	 */
	public static function locate( string $name ): string {
		$name = ltrim( str_replace( array( '..', '\\' ), array( '', '/' ), $name ), '/' );

		/**
		 * Filters the theme directory that may contain template overrides.
		 *
		 * @param string $path Directory name inside the theme.
		 */
		$theme_dir = trailingslashit( (string) apply_filters( 'bwcf/template_path', 'beziworld-checkout-fields-for-woocommerce/' ) );
		$found     = locate_template( array( $theme_dir . $name ) );
		if ( '' === $found ) {
			$found = BWCF_DIR . 'templates/' . $name;
		}

		/**
		 * Filters the template file used for rendering.
		 *
		 * @param string $found Absolute path.
		 * @param string $name  Template name.
		 */
		return (string) apply_filters( 'bwcf/locate_template', $found, $name );
	}

	/**
	 * Renders a template with variables.
	 *
	 * @param string               $name Template name.
	 * @param array<string, mixed> $args Variables available in the template as $args.
	 */
	public static function render( string $name, array $args = array() ): void {
		$file = self::locate( $name );
		if ( ! is_readable( $file ) ) {
			return;
		}

		/**
		 * Fires before a template is rendered.
		 *
		 * @param string $name Template name.
		 * @param array  $args Template variables.
		 */
		do_action( 'bwcf/before_template', $name, $args );

		( static function ( string $bwcf_template_file, array $args ): void {
			include $bwcf_template_file;
		} )( $file, $args );

		/**
		 * Fires after a template is rendered.
		 *
		 * @param string $name Template name.
		 * @param array  $args Template variables.
		 */
		do_action( 'bwcf/after_template', $name, $args );
	}

	/**
	 * Renders a template into a string.
	 *
	 * @param string               $name Template name.
	 * @param array<string, mixed> $args Variables.
	 * @return string
	 */
	public static function capture( string $name, array $args = array() ): string {
		ob_start();
		self::render( $name, $args );
		return (string) ob_get_clean();
	}
}
