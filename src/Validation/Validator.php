<?php
/**
 * Server-side validation of field values.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Validation;

use Beziworld\CheckoutFields\Config\Schema;
use Beziworld\CheckoutFields\Fields\Labels;
use Beziworld\CheckoutFields\Fields\Values;

defined( 'ABSPATH' ) || exit;

/**
 * Checks one value against the type, the option list and the validation
 * settings of its field. The same checks run for the classic checkout, the
 * checkout block, My Account, the order screen and the REST API, so a value
 * that passes once passes everywhere.
 */
class Validator {

	/**
	 * Validates a normalised value. Empty values are valid here; required
	 * fields are checked by the caller, because conditions decide whether a
	 * field is required at all.
	 *
	 * @param array<string, mixed> $field   Field configuration.
	 * @param string               $value   Normalised value.
	 * @param string               $country Country of the related address, for postcode and phone rules.
	 * @return string Error message, or an empty string when the value is valid.
	 */
	public static function validate( array $field, string $value, string $country = '' ): string {
		if ( '' === $value || 'file' === $field['type'] ) {
			return '';
		}
		$label = wp_strip_all_tags( Labels::label( $field ) );
		$error = self::check( $field, $value, $country, $label );
		if ( '' !== $error && '' !== (string) $field['validation']['message'] ) {
			$error = Labels::text( (string) $field['validation']['message'], $field['key'] . '.message' );
		}

		/**
		 * Filters the validation result of a field value.
		 *
		 * @param string               $error   Error message, empty when valid.
		 * @param array<string, mixed> $field   Field configuration.
		 * @param string               $value   Value.
		 * @param string               $country Country of the related address.
		 */
		return (string) apply_filters( 'bwcf/validate_field', $error, $field, $value, $country );
	}

	/**
	 * Runs the checks.
	 *
	 * @param array<string, mixed> $field   Field.
	 * @param string               $value   Value.
	 * @param string               $country Country.
	 * @param string               $label   Plain label.
	 * @return string
	 */
	private static function check( array $field, string $value, string $country, string $label ): string {
		$type = (string) $field['type'];
		$v    = $field['validation'];

		if ( 'custom' === ( $field['origin'] ?? 'custom' ) && ! empty( $field['options'] ) && in_array( $type, array( 'select', 'radio', 'multiselect', 'multicheckbox' ), true ) ) {
			$allowed = array_map( 'strval', array_column( $field['options'], 'value' ) );
			foreach ( Values::split( $value, $type ) as $item ) {
				if ( ! in_array( $item, $allowed, true ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s: please choose one of the available options.', 'beziworld-checkout-fields-for-woocommerce' ), $label );
				}
			}
		}

		if ( 'custom' !== ( $field['origin'] ?? 'custom' ) ) {
			$type = '';
		}
		switch ( $type ) {
			case 'checkbox':
			case 'consent':
				if ( '1' !== $value ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s has an invalid value.', 'beziworld-checkout-fields-for-woocommerce' ), $label );
				}
				break;
			case 'number':
				if ( ! is_numeric( $value ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s must be a number.', 'beziworld-checkout-fields-for-woocommerce' ), $label );
				}
				if ( '' !== $v['min'] && (float) $value < (float) $v['min'] ) {
					/* translators: 1: field label, 2: minimum. */
					return sprintf( __( '%1$s must be at least %2$s.', 'beziworld-checkout-fields-for-woocommerce' ), $label, $v['min'] );
				}
				if ( '' !== $v['max'] && (float) $value > (float) $v['max'] ) {
					/* translators: 1: field label, 2: maximum. */
					return sprintf( __( '%1$s must be at most %2$s.', 'beziworld-checkout-fields-for-woocommerce' ), $label, $v['max'] );
				}
				break;
			case 'email':
				if ( ! is_email( $value ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s is not a valid e-mail address.', 'beziworld-checkout-fields-for-woocommerce' ), $label );
				}
				break;
			case 'url':
				if ( ! preg_match( '#^https?://[^\s/$.?\#][^\s]*$#i', $value ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s is not a valid web address.', 'beziworld-checkout-fields-for-woocommerce' ), $label );
				}
				break;
			case 'date':
				$date = \DateTime::createFromFormat( '!Y-m-d', $value );
				if ( false === $date || $date->format( 'Y-m-d' ) !== $value ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s is not a valid date.', 'beziworld-checkout-fields-for-woocommerce' ), $label );
				}
				if ( '' !== $v['min'] && $value < self::relative_date( $v['min'] ) ) {
					/* translators: 1: field label, 2: date. */
					return sprintf( __( '%1$s cannot be earlier than %2$s.', 'beziworld-checkout-fields-for-woocommerce' ), $label, self::relative_date( $v['min'] ) );
				}
				if ( '' !== $v['max'] && $value > self::relative_date( $v['max'] ) ) {
					/* translators: 1: field label, 2: date. */
					return sprintf( __( '%1$s cannot be later than %2$s.', 'beziworld-checkout-fields-for-woocommerce' ), $label, self::relative_date( $v['max'] ) );
				}
				break;
			case 'time':
				if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s is not a valid time (HH:MM).', 'beziworld-checkout-fields-for-woocommerce' ), $label );
				}
				break;
			case 'color':
				if ( ! preg_match( '/^#[0-9a-fA-F]{6}$/', $value ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s is not a valid colour.', 'beziworld-checkout-fields-for-woocommerce' ), $label );
				}
				break;
		}

		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value ) : strlen( $value );
		if ( (int) $v['min_length'] > 0 && $length < (int) $v['min_length'] ) {
			/* translators: 1: field label, 2: number of characters. */
			return sprintf( __( '%1$s must have at least %2$d characters.', 'beziworld-checkout-fields-for-woocommerce' ), $label, (int) $v['min_length'] );
		}
		if ( (int) $v['max_length'] > 0 && $length > (int) $v['max_length'] ) {
			/* translators: 1: field label, 2: number of characters. */
			return sprintf( __( '%1$s can have at most %2$d characters.', 'beziworld-checkout-fields-for-woocommerce' ), $label, (int) $v['max_length'] );
		}

		return self::rule( (string) $v['rule'], $value, $country, $label, (string) $v['pattern'] );
	}

	/**
	 * Applies a named rule.
	 *
	 * @param string $rule    Rule.
	 * @param string $value   Value.
	 * @param string $country Country.
	 * @param string $label   Label.
	 * @param string $pattern Custom pattern.
	 * @return string
	 */
	public static function rule( string $rule, string $value, string $country, string $label, string $pattern = '' ): string {
		$ok = true;
		switch ( $rule ) {
			case '':
				return '';
			case 'email':
				$ok = (bool) is_email( $value );
				break;
			case 'phone':
				$ok = class_exists( 'WC_Validation' ) ? \WC_Validation::is_phone( $value ) : (bool) preg_match( '/^[\d\s\+\-\(\)\.\/]{5,}$/', $value );
				break;
			case 'postcode':
				$ok = '' === $country || ! class_exists( 'WC_Validation' ) || \WC_Validation::is_postcode( $value, $country );
				break;
			case 'nip':
				$ok = Identifiers::nip( $value );
				break;
			case 'pesel':
				$ok = Identifiers::pesel( $value );
				break;
			case 'regon':
				$ok = Identifiers::regon( $value );
				break;
			case 'vat_eu':
				$ok = Identifiers::vat_eu( $value, $country );
				break;
			case 'digits':
				$ok = (bool) preg_match( '/^\d+$/', $value );
				break;
			case 'letters':
				$ok = (bool) preg_match( '/^[\p{L}\s\'\-]+$/u', $value );
				break;
			case 'regex':
				$ok = '' === $pattern || 1 === @preg_match( Schema::delimit( $pattern ), $value ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- User supplied pattern, validated on save.
				break;
			default:
				/**
				 * Validates a value with a rule added through bwcf/validation_rules.
				 *
				 * @param bool   $ok      Whether the value is valid.
				 * @param string $value   Value.
				 * @param string $country Country.
				 */
				$ok = (bool) apply_filters( "bwcf/validate/{$rule}", true, $value, $country );
		}
		if ( $ok ) {
			return '';
		}
		$messages = array(
			/* translators: %s: field label. */
			'email'    => __( '%s is not a valid e-mail address.', 'beziworld-checkout-fields-for-woocommerce' ),
			/* translators: %s: field label. */
			'phone'    => __( '%s is not a valid phone number.', 'beziworld-checkout-fields-for-woocommerce' ),
			/* translators: %s: field label. */
			'postcode' => __( '%s is not a valid postcode for the selected country.', 'beziworld-checkout-fields-for-woocommerce' ),
			/* translators: %s: field label. */
			'nip'      => __( '%s is not a valid Polish tax number (NIP).', 'beziworld-checkout-fields-for-woocommerce' ),
			/* translators: %s: field label. */
			'pesel'    => __( '%s is not a valid PESEL number.', 'beziworld-checkout-fields-for-woocommerce' ),
			/* translators: %s: field label. */
			'regon'    => __( '%s is not a valid REGON number.', 'beziworld-checkout-fields-for-woocommerce' ),
			/* translators: %s: field label. */
			'vat_eu'   => __( '%s is not a valid EU VAT number. Enter it with the country prefix, for example PL1234567890.', 'beziworld-checkout-fields-for-woocommerce' ),
			/* translators: %s: field label. */
			'digits'   => __( '%s may contain digits only.', 'beziworld-checkout-fields-for-woocommerce' ),
			/* translators: %s: field label. */
			'letters'  => __( '%s may contain letters only.', 'beziworld-checkout-fields-for-woocommerce' ),
		);
		/* translators: %s: field label. */
		$message = $messages[ $rule ] ?? __( '%s has an invalid format.', 'beziworld-checkout-fields-for-woocommerce' );
		return sprintf( $message, $label );
	}

	/**
	 * Resolves a date limit: an absolute date (YYYY-MM-DD) or a number of days from today (+3, -1, 0).
	 *
	 * @param string $limit Limit.
	 * @return string Y-m-d.
	 */
	public static function relative_date( string $limit ): string {
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $limit ) ) {
			return $limit;
		}
		$days = (int) $limit;
		$now  = new \DateTime( 'now', wp_timezone() );
		$now->modify( ( $days >= 0 ? '+' : '' ) . $days . ' days' );
		return $now->format( 'Y-m-d' );
	}
}
