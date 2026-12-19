<?php
/**
 * Sanitised access to request data.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Reads submitted form data, verifies WooCommerce nonces and sanitises every
 * key and value before the data reaches the plugin or extension callbacks.
 */
class Input {

	/**
	 * Nonce field and action of the classic checkout submission.
	 */
	public const CHECKOUT = array( 'woocommerce-process-checkout-nonce', 'woocommerce-process_checkout' );

	/**
	 * Nonce field and action of the order review refresh.
	 */
	public const REVIEW = array( 'security', 'update-order-review' );

	/**
	 * Nonce field and action of the My Account address form.
	 */
	public const ADDRESS = array( 'woocommerce-edit-address-nonce', 'woocommerce-edit_address' );

	/**
	 * Whether the request carries a valid nonce.
	 *
	 * @param array{0: string, 1: string} $nonce Field name and action, one of the class constants.
	 * @return bool
	 */
	public static function verified( array $nonce ): bool {
		list( $field, $action ) = $nonce;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce itself is read here to be verified.
		$value = isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
		return '' !== $value && false !== wp_verify_nonce( $value, $action );
	}

	/**
	 * The sanitised POST body of a request with a valid nonce.
	 *
	 * @param array{0: string, 1: string} $nonce Field name and action, one of the class constants.
	 * @return array<string, mixed> Empty when the nonce is missing or invalid.
	 */
	public static function post( array $nonce ): array {
		if ( ! self::verified( $nonce ) ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; every key and value is sanitised by clean().
		return self::clean( wp_unslash( $_POST ) );
	}

	/**
	 * One sanitised POST value of a request with a valid nonce.
	 *
	 * @param string                      $key   Field name.
	 * @param array{0: string, 1: string} $nonce Field name and action, one of the class constants.
	 * @return string|array<mixed>
	 */
	public static function value( string $key, array $nonce ) {
		if ( ! self::verified( $nonce ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; the value is sanitised by clean().
		$raw   = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
		$value = self::clean( array( $raw ) );
		return $value[0] ?? '';
	}

	/**
	 * The sanitised form serialised in the post_data parameter of the order review refresh.
	 *
	 * @return array<string, mixed> Empty when the nonce is missing or invalid.
	 */
	public static function review_form(): array {
		if ( ! self::verified( self::REVIEW ) ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		if ( ! isset( $_POST['post_data'] ) || ! is_string( $_POST['post_data'] ) ) {
			return array();
		}
		// The serialised form is URL-encoded, so text sanitisation would strip its
		// percent-encoded octets; parse() sanitises every decoded key and value instead.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; sanitised by parse().
		return self::parse( wp_unslash( $_POST['post_data'] ) );
	}

	/**
	 * Parses a URL-encoded form and sanitises the result.
	 *
	 * @param string $query Serialised form.
	 * @return array<string, mixed>
	 */
	public static function parse( string $query ): array {
		$values = array();
		parse_str( $query, $values );
		return self::clean( is_array( $values ) ? $values : array() );
	}

	/**
	 * Sanitises an array of submitted values recursively.
	 *
	 * Keys keep only the characters WooCommerce field names use. Values are
	 * plain text: tags and invalid UTF-8 are removed while line breaks are
	 * kept, so textarea fields survive. Type-specific normalisation happens
	 * later in Values::normalize().
	 *
	 * @param array<mixed> $values Unslashed values.
	 * @param int          $depth  Current nesting level.
	 * @return array<mixed>
	 */
	public static function clean( array $values, int $depth = 0 ): array {
		$out = array();
		foreach ( $values as $key => $value ) {
			$key = is_int( $key ) ? $key : (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $key );
			if ( '' === $key ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$out[ $key ] = $depth < 3 ? self::clean( $value, $depth + 1 ) : array();
			} elseif ( is_scalar( $value ) ) {
				$out[ $key ] = sanitize_textarea_field( (string) $value );
			}
		}
		return $out;
	}
}
