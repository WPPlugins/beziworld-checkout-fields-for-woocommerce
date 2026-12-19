<?php
/**
 * General settings.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Settings that are not part of the field configuration (option bwcf_settings).
 */
class Settings {

	public const OPTION = 'bwcf_settings';

	/**
	 * Cache.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $cache = null;

	/**
	 * Defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'block_mode'      => 'auto',
			'safe_mode'       => false,
			'live_validation' => true,
			'link_days'       => 7,
			'temp_hours'      => 24,
			'admin_file_mail' => true,
			'fee_tax_class'   => '',
			'order_column'    => false,
			'delete_data'     => false,
		);
	}

	/**
	 * All settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = self::sanitize( is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();

		/**
		 * Filters a setting value.
		 *
		 * @param mixed  $value Value.
		 * @param string $key   Key.
		 */
		return apply_filters( 'bwcf/setting', $all[ $key ] ?? null, $key );
	}

	/**
	 * Sanitises input.
	 *
	 * @param array<string, mixed> $raw Input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $raw ): array {
		$d   = self::defaults();
		$out = array();
		$out['block_mode']      = in_array( $raw['block_mode'] ?? '', array( 'auto', 'always', 'never' ), true ) ? $raw['block_mode'] : $d['block_mode'];
		$out['safe_mode']       = Schema::bool( $raw['safe_mode'] ?? $d['safe_mode'] );
		$out['live_validation'] = Schema::bool( $raw['live_validation'] ?? $d['live_validation'] );
		$out['link_days']       = max( 1, min( 365, absint( $raw['link_days'] ?? $d['link_days'] ) ) );
		$out['temp_hours']      = max( 1, min( 168, absint( $raw['temp_hours'] ?? $d['temp_hours'] ) ) );
		$out['admin_file_mail'] = Schema::bool( $raw['admin_file_mail'] ?? $d['admin_file_mail'] );
		$out['fee_tax_class']   = sanitize_title( (string) ( $raw['fee_tax_class'] ?? '' ) );
		$out['order_column']    = Schema::bool( $raw['order_column'] ?? $d['order_column'] );
		$out['delete_data']     = Schema::bool( $raw['delete_data'] ?? $d['delete_data'] );
		return $out;
	}

	/**
	 * Saves settings.
	 *
	 * @param array<string, mixed> $raw Input.
	 * @return array<string, mixed>
	 */
	public static function save( array $raw ): array {
		$clean = self::sanitize( array_merge( self::all(), $raw ) );
		update_option( self::OPTION, $clean, true );
		self::$cache = null;
		return $clean;
	}

	/**
	 * Clears the cache.
	 */
	public static function flush(): void {
		self::$cache = null;
	}
}
