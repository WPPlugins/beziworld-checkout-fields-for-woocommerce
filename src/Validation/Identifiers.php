<?php
/**
 * Checksums of Polish identifiers and EU VAT number formats.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Validation;

defined( 'ABSPATH' ) || exit;

/**
 * Pure functions without WordPress dependencies, so they are easy to test
 * and to reuse from other plugins (see bwcf_validate_identifier()).
 */
class Identifiers {

	/**
	 * Removes spaces, dashes and dots.
	 *
	 * @param string $value Input.
	 * @return string
	 */
	public static function compact( string $value ): string {
		return strtoupper( (string) preg_replace( '/[\s\-\.]/', '', $value ) );
	}

	/**
	 * Polish tax number (NIP): 10 digits with a weighted modulo 11 checksum.
	 * An optional PL prefix is accepted.
	 *
	 * @param string $value Input.
	 * @return bool
	 */
	public static function nip( string $value ): bool {
		$value = self::compact( $value );
		if ( 0 === strpos( $value, 'PL' ) ) {
			$value = substr( $value, 2 );
		}
		if ( ! preg_match( '/^\d{10}$/', $value ) || '0000000000' === $value ) {
			return false;
		}
		$weights = array( 6, 5, 7, 2, 3, 4, 5, 6, 7 );
		$sum     = 0;
		foreach ( $weights as $i => $weight ) {
			$sum += $weight * (int) $value[ $i ];
		}
		$check = $sum % 11;
		return 10 !== $check && (int) $value[9] === $check;
	}

	/**
	 * Polish personal number (PESEL): 11 digits, checksum and a valid birth date.
	 *
	 * @param string $value Input.
	 * @return bool
	 */
	public static function pesel( string $value ): bool {
		$value = self::compact( $value );
		if ( ! preg_match( '/^\d{11}$/', $value ) ) {
			return false;
		}
		$weights = array( 1, 3, 7, 9, 1, 3, 7, 9, 1, 3 );
		$sum     = 0;
		foreach ( $weights as $i => $weight ) {
			$sum += $weight * (int) $value[ $i ];
		}
		if ( ( 10 - $sum % 10 ) % 10 !== (int) $value[10] ) {
			return false;
		}
		$year  = (int) substr( $value, 0, 2 );
		$month = (int) substr( $value, 2, 2 );
		$day   = (int) substr( $value, 4, 2 );
		$map   = array(
			0  => 1900,
			20 => 2000,
			40 => 2100,
			60 => 2200,
			80 => 1800,
		);
		$base  = (int) ( floor( $month / 20 ) * 20 );
		if ( ! isset( $map[ $base ] ) ) {
			return false;
		}
		return checkdate( $month - $base, $day, $map[ $base ] + $year );
	}

	/**
	 * Polish business register number (REGON): 9 or 14 digits with checksum.
	 *
	 * @param string $value Input.
	 * @return bool
	 */
	public static function regon( string $value ): bool {
		$value = self::compact( $value );
		if ( preg_match( '/^\d{9}$/', $value ) ) {
			$weights = array( 8, 9, 2, 3, 4, 5, 6, 7 );
		} elseif ( preg_match( '/^\d{14}$/', $value ) ) {
			if ( ! self::regon( substr( $value, 0, 9 ) ) ) {
				return false;
			}
			$weights = array( 2, 4, 8, 5, 0, 9, 7, 3, 6, 1, 2, 4, 8 );
		} else {
			return false;
		}
		$sum = 0;
		foreach ( $weights as $i => $weight ) {
			$sum += $weight * (int) $value[ $i ];
		}
		$check = $sum % 11;
		if ( 10 === $check ) {
			$check = 0;
		}
		return (int) $value[ count( $weights ) ] === $check;
	}

	/**
	 * Formats of EU VAT numbers (VIES), keyed by the country prefix.
	 *
	 * @return array<string, string> Prefix => pattern of the part after the prefix.
	 */
	public static function vat_patterns(): array {
		return array(
			'AT' => 'U\d{8}',
			'BE' => '[01]\d{9}',
			'BG' => '\d{9,10}',
			'CY' => '\d{8}[A-Z]',
			'CZ' => '\d{8,10}',
			'DE' => '\d{9}',
			'DK' => '\d{8}',
			'EE' => '\d{9}',
			'EL' => '\d{9}',
			'ES' => '[A-Z0-9]\d{7}[A-Z0-9]',
			'FI' => '\d{8}',
			'FR' => '[A-HJ-NP-Z0-9]{2}\d{9}',
			'HR' => '\d{11}',
			'HU' => '\d{8}',
			'IE' => '(\d{7}[A-W][A-I]?|\d[A-Z+*]\d{5}[A-W])',
			'IT' => '\d{11}',
			'LT' => '(\d{9}|\d{12})',
			'LU' => '\d{8}',
			'LV' => '\d{11}',
			'MT' => '\d{8}',
			'NL' => '\d{9}B\d{2}',
			'PL' => '\d{10}',
			'PT' => '\d{9}',
			'RO' => '\d{2,10}',
			'SE' => '\d{12}',
			'SI' => '\d{8}',
			'SK' => '\d{10}',
			'XI' => '(\d{9}|\d{12}|GD\d{3}|HA\d{3})',
		);
	}

	/**
	 * EU VAT number format check. The country prefix is required unless a
	 * country is given; Greece accepts GR as well as EL. Polish numbers are
	 * also checked with the NIP checksum.
	 *
	 * @param string $value   Input.
	 * @param string $country Country code of the customer, used when the prefix is missing.
	 * @return bool
	 */
	public static function vat_eu( string $value, string $country = '' ): bool {
		$value    = self::compact( $value );
		$patterns = self::vat_patterns();
		$prefix   = substr( $value, 0, 2 );
		if ( 'GR' === $prefix ) {
			$prefix = 'EL';
		}
		if ( isset( $patterns[ $prefix ] ) ) {
			$number = substr( $value, 2 );
		} else {
			$prefix = 'GR' === strtoupper( $country ) ? 'EL' : strtoupper( $country );
			$number = $value;
			if ( ! isset( $patterns[ $prefix ] ) ) {
				return false;
			}
		}
		if ( ! preg_match( '/^' . $patterns[ $prefix ] . '$/', $number ) ) {
			return false;
		}
		return 'PL' === $prefix ? self::nip( $number ) : true;
	}
}
