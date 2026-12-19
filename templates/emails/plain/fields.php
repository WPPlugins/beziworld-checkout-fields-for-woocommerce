<?php
/**
 * Field values in plain text e-mails.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-checkout-fields-for-woocommerce/emails/plain/fields.php.
 *
 * @package Beziworld\CheckoutFields
 *
 * @var array $args {
 *     @type WC_Order $order   Order.
 *     @type array    $entries Entries: key, label, display, url.
 * }
 */

defined( 'ABSPATH' ) || exit;

echo "\n" . esc_html( wc_strtoupper( __( 'Additional information', 'beziworld-checkout-fields-for-woocommerce' ) ) ) . "\n\n";
foreach ( (array) $args['entries'] as $bwcf_entry ) {
	echo esc_html( wp_strip_all_tags( (string) $bwcf_entry['label'] ) ) . ': ' . esc_html( wp_strip_all_tags( (string) $bwcf_entry['display'] ) );
	if ( ! empty( $bwcf_entry['url'] ) ) {
		echo ' ' . esc_url( (string) $bwcf_entry['url'] );
	}
	echo "\n";
}
echo "\n";
