<?php
/**
 * Normalisation and formatting of field values.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Converts submitted values (strings, arrays, booleans from the Store API)
 * into the stored string form and stored values into display text.
 *
 * Multi-value fields are stored as option values joined with ", ", the
 * format WooCommerce itself uses for multi-select fields, so invoice and
 * export plugins can read them without knowing this plugin.
 */
class Values {

	public const SEPARATOR = ', ';

	/**
	 * Normalises a submitted value for storage.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $raw   Submitted value.
	 * @return string
	 */
	public static function normalize( array $field, $raw ): string {
		$type = (string) $field['type'];
		if ( Types::is_multi( $type ) ) {
			$items = is_array( $raw ) ? $raw : self::split( is_scalar( $raw ) ? (string) $raw : '', $type );
			$items = array_values(
				array_unique(
					array_filter(
						array_map(
							static function ( $item ) {
								return is_scalar( $item ) ? trim( sanitize_text_field( (string) $item ) ) : '';
							},
							$items
						),
						'strlen'
					)
				)
			);
			return implode( self::SEPARATOR, $items );
		}
		if ( is_array( $raw ) ) {
			$raw = reset( $raw );
		}
		if ( is_bool( $raw ) ) {
			$raw = $raw ? '1' : '';
		}
		$raw = is_scalar( $raw ) ? (string) $raw : '';
		switch ( $type ) {
			case 'checkbox':
			case 'consent':
				return in_array( strtolower( trim( $raw ) ), array( '', '0', 'false', 'no', 'off' ), true ) ? '' : '1';
			case 'textarea':
				return trim( sanitize_textarea_field( $raw ) );
			case 'email':
				return trim( sanitize_text_field( $raw ) );
			case 'number':
				return trim( str_replace( ',', '.', sanitize_text_field( $raw ) ) );
			case 'color':
				return strtolower( trim( sanitize_text_field( $raw ) ) );
			case 'url':
				return trim( esc_url_raw( trim( $raw ) ) );
			default:
				return trim( sanitize_text_field( $raw ) );
		}
	}

	/**
	 * Splits a stored multi value.
	 *
	 * @param string $value Stored value.
	 * @param string $type  Field type.
	 * @return string[]
	 */
	public static function split( string $value, string $type ): array {
		if ( '' === $value ) {
			return array();
		}
		if ( ! Types::is_multi( $type ) ) {
			return array( $value );
		}
		return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' ) );
	}

	/**
	 * Human readable value: option labels instead of values, Yes for ticked checkboxes.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param string               $value Stored value.
	 * @return string Plain text.
	 */
	public static function display( array $field, string $value ): string {
		if ( '' === $value ) {
			return '';
		}
		$type = (string) $field['type'];
		if ( in_array( $type, array( 'checkbox', 'consent' ), true ) ) {
			return '1' === $value ? __( 'Yes', 'beziworld-checkout-fields-for-woocommerce' ) : $value;
		}
		if ( ! empty( $field['options'] ) ) {
			$labels = array();
			foreach ( $field['options'] as $option ) {
				$labels[ (string) $option['value'] ] = Labels::option( $field, $option );
			}
			$out = array();
			foreach ( self::split( $value, $type ) as $item ) {
				$out[] = $labels[ $item ] ?? $item;
			}
			return implode( self::SEPARATOR, $out );
		}
		if ( 'date' === $type ) {
			$time = strtotime( $value . ' 00:00:00' );
			return false === $time ? $value : date_i18n( (string) get_option( 'date_format' ), $time );
		}

		/**
		 * Filters the display text of a stored value.
		 *
		 * @param string               $value Display text.
		 * @param array<string, mixed> $field Field.
		 */
		return (string) apply_filters( 'bwcf/display_value', $value, $field );
	}
}
