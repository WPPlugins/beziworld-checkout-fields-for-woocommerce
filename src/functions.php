<?php
/**
 * Public functions for themes, add-ons and other plugins.
 *
 * @package Beziworld\CheckoutFields
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'bwcf' ) ) {
	/**
	 * Service container of the plugin.
	 *
	 * @return \Beziworld\CheckoutFields\Plugin
	 */
	function bwcf() {
		return \Beziworld\CheckoutFields\Plugin::instance();
	}
}

if ( ! function_exists( 'bwcf_get_order_fields' ) ) {
	/**
	 * Values of the configured checkout fields of an order, for invoices,
	 * exports and integrations.
	 *
	 * @param int|\WC_Order $order   Order or order id.
	 * @param string        $context Display flag (admin, emails, thankyou) or empty for all.
	 * @return array<int, array<string, mixed>> Entries: key, label, value, display, section, type, file.
	 */
	function bwcf_get_order_fields( $order, string $context = '' ): array {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( absint( $order ) );
		return $order instanceof \WC_Order ? bwcf()->orders()->values( $order, $context ) : array();
	}
}

if ( ! function_exists( 'bwcf_get_order_field' ) ) {
	/**
	 * One stored value of an order.
	 *
	 * @param int|\WC_Order $order   Order or order id.
	 * @param string        $key     Field name.
	 * @param bool          $display Whether to return the display text (option labels) instead of the stored value.
	 * @return string
	 */
	function bwcf_get_order_field( $order, string $key, bool $display = false ): string {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( absint( $order ) );
		if ( ! $order instanceof \WC_Order ) {
			return '';
		}
		$value = $order->get_meta( '_' . sanitize_key( $key ), true );
		$value = is_scalar( $value ) ? (string) $value : '';
		$field = bwcf()->config()->field( sanitize_key( $key ) );
		return $display && null !== $field ? \Beziworld\CheckoutFields\Fields\Values::display( $field, $value ) : $value;
	}
}

if ( ! function_exists( 'bwcf_validate_identifier' ) ) {
	/**
	 * Validates a Polish NIP, PESEL, REGON or an EU VAT number.
	 *
	 * @param string $type    nip, pesel, regon or vat_eu.
	 * @param string $value   Value.
	 * @param string $country Country for VAT numbers without a prefix.
	 * @return bool
	 */
	function bwcf_validate_identifier( string $type, string $value, string $country = '' ): bool {
		switch ( $type ) {
			case 'nip':
				return \Beziworld\CheckoutFields\Validation\Identifiers::nip( $value );
			case 'pesel':
				return \Beziworld\CheckoutFields\Validation\Identifiers::pesel( $value );
			case 'regon':
				return \Beziworld\CheckoutFields\Validation\Identifiers::regon( $value );
			case 'vat_eu':
				return \Beziworld\CheckoutFields\Validation\Identifiers::vat_eu( $value, $country );
		}
		return false;
	}
}
