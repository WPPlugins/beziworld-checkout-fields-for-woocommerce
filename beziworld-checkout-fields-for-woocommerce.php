<?php
/**
 * Plugin Name:          Beziworld - Checkout Fields for WooCommerce
 * Plugin URI:           https://beziworld.eu/projekty/checkout-fields
 * Description:          Edit, reorder, hide and add WooCommerce checkout fields in the classic and block checkout: 19 field types, custom sections, conditional logic, validation (NIP, PESEL, REGON, EU VAT), field fees and secure file uploads.
 * Version:              1.0.0
 * Requires at least:    6.6
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Beziworld
 * Author URI:           https://beziworld.eu/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          beziworld-checkout-fields-for-woocommerce
 * Domain Path:          /languages
 * WC requires at least: 8.6
 * WC tested up to:      11.3
 *
 * @package Beziworld\CheckoutFields
 */

defined( 'ABSPATH' ) || exit;

define( 'BWCF_VERSION', '1.0.0' );
define( 'BWCF_FILE', __FILE__ );
define( 'BWCF_DIR', plugin_dir_path( __FILE__ ) );
define( 'BWCF_URL', plugin_dir_url( __FILE__ ) );

require_once BWCF_DIR . 'src/Support/Autoloader.php';
\Beziworld\CheckoutFields\Support\Autoloader::register( 'Beziworld\\CheckoutFields\\', BWCF_DIR . 'src/' );
require_once BWCF_DIR . 'src/functions.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BWCF_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', BWCF_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( \Beziworld\CheckoutFields\Install\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Beziworld\CheckoutFields\Install\Installer::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \Beziworld\CheckoutFields\Plugin::class, 'boot' ), 20 );
