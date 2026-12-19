<?php
/**
 * Detection of WooCommerce core fields and fields of other plugins.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Fields;

use Beziworld\CheckoutFields\Checkout\Classic;
use Beziworld\CheckoutFields\Config\Repository;
use Beziworld\CheckoutFields\Config\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the field lists of the editor: the configuration merged with the
 * fields WooCommerce and other plugins currently provide.
 *
 * Fields that other plugins add only on the checkout page are remembered
 * the first time the checkout is shown (option bwcf_detected), so they also
 * appear in the editor.
 */
class Detector {

	public const OPTION = 'bwcf_detected';

	/**
	 * Configuration.
	 *
	 * @var Repository
	 */
	private $repo;

	/**
	 * Creates the detector.
	 *
	 * @param Repository $repo Configuration.
	 */
	public function __construct( Repository $repo ) {
		$this->repo = $repo;
	}

	/**
	 * Remembers fields of other plugins seen on the checkout.
	 *
	 * @param array<string, mixed> $fields Checkout fields by group.
	 */
	public function remember( array $fields ): void {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$custom = $this->repo->custom_fields( false );
		$core   = $this->core_keys();
		$seen   = array();
		foreach ( array( 'billing', 'shipping', 'order' ) as $group ) {
			foreach ( (array) ( $fields[ $group ] ?? array() ) as $key => $args ) {
				if ( ! is_array( $args ) || isset( $custom[ $key ] ) || in_array( $key, $core[ $group ], true ) ) {
					continue;
				}
				$seen[ $group ][ (string) $key ] = array(
					'label'    => wp_strip_all_tags( (string) ( $args['label'] ?? $key ) ),
					'type'     => sanitize_key( (string) ( $args['type'] ?? 'text' ) ),
					'required' => ! empty( $args['required'] ),
					'priority' => (int) ( $args['priority'] ?? 0 ),
				);
			}
		}
		$stored = get_option( self::OPTION, array() );
		if ( $stored !== $seen ) {
			update_option( self::OPTION, $seen, false );
		}
	}

	/**
	 * Core field keys by section.
	 *
	 * @return array<string, string[]>
	 */
	public function core_keys(): array {
		$address = function_exists( 'WC' ) && WC()->countries ? array_keys( WC()->countries->get_default_address_fields() ) : array();
		$out     = array(
			'billing'  => array(),
			'shipping' => array(),
			'order'    => array( 'order_comments' ),
		);
		foreach ( $address as $name ) {
			$out['billing'][]  = 'billing_' . $name;
			$out['shipping'][] = 'shipping_' . $name;
		}
		$out['billing'][] = 'billing_phone';
		$out['billing'][] = 'billing_email';
		$out['billing']   = array_values( array_unique( $out['billing'] ) );
		return $out;
	}

	/**
	 * Fields WooCommerce and other plugins provide for a section, without the changes of this plugin.
	 *
	 * @param string $section billing, shipping or order.
	 * @return array<string, array<string, mixed>> Key => form field.
	 */
	public function source_fields( string $section ): array {
		if ( ! function_exists( 'WC' ) || ! WC()->countries ) {
			return array();
		}
		$fields = array();
		Classic::$bypass = true;
		try {
			if ( 'order' === $section ) {
				$fields = array(
					'order_comments' => array(
						'type'        => 'textarea',
						'label'       => __( 'Order notes', 'beziworld-checkout-fields-for-woocommerce' ),
						'placeholder' => __( 'Notes about your order, for example special notes for delivery.', 'beziworld-checkout-fields-for-woocommerce' ),
						'required'    => false,
						'priority'    => 10,
					),
				);
			} else {
				$fields = WC()->countries->get_address_fields( WC()->countries->get_base_country(), $section . '_' );
			}
		} catch ( \Throwable $e ) {
			$fields = array();
		}
		Classic::$bypass = false;
		$detected = get_option( self::OPTION, array() );
		foreach ( (array) ( $detected[ $section ] ?? array() ) as $key => $info ) {
			if ( ! isset( $fields[ $key ] ) ) {
				$fields[ $key ] = (array) $info;
			}
		}
		uasort(
			$fields,
			static function ( $a, $b ) {
				return (int) ( $a['priority'] ?? 0 ) <=> (int) ( $b['priority'] ?? 0 );
			}
		);
		return $fields;
	}

	/**
	 * Sections as edited in the admin: configuration merged with the source fields.
	 *
	 * Each core or third-party field gets a "source" entry with the WooCommerce
	 * label, placeholder and required flag, which the editor shows as defaults.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function editor_sections(): array {
		$config = $this->repo->get();
		$core   = $this->core_keys();
		$out    = array();
		foreach ( $config['sections'] as $sid => $section ) {
			$fields = array();
			$known  = array();
			$source = in_array( $sid, array( 'billing', 'shipping', 'order' ), true ) ? $this->source_fields( (string) $sid ) : array();
			foreach ( $section['fields'] as $field ) {
				if ( 'custom' !== $field['origin'] ) {
					if ( ! isset( $source[ $field['key'] ] ) ) {
						$field['missing'] = true;
					} else {
						$field['source'] = self::source_info( $source[ $field['key'] ] );
					}
				}
				$known[ $field['key'] ] = true;
				$fields[]               = $field;
			}
			foreach ( $source as $key => $args ) {
				if ( isset( $known[ $key ] ) || ! is_array( $args ) ) {
					continue;
				}
				$origin = in_array( $key, $core[ $sid ] ?? array(), true ) ? 'core' : 'external';
				$field  = Schema::sanitize_field(
					array(
						'key'      => $key,
						'origin'   => $origin,
						'type'     => (string) ( $args['type'] ?? 'text' ),
						'required' => ! empty( $args['required'] ),
						'width'    => self::width( (array) ( $args['class'] ?? array() ) ),
					),
					(string) $sid
				);
				if ( null === $field ) {
					continue;
				}
				$field['source'] = self::source_info( $args );
				$field['fresh']  = true;
				$fields[]        = $field;
			}
			$section['fields'] = self::order_fresh( $fields );
			$out[ $sid ]       = $section;
		}
		return $out;
	}

	/**
	 * Display defaults of a source field.
	 *
	 * @param array<string, mixed> $args Form field.
	 * @return array<string, mixed>
	 */
	private static function source_info( array $args ): array {
		return array(
			'label'       => wp_strip_all_tags( (string) ( $args['label'] ?? '' ) ),
			'placeholder' => (string) ( $args['placeholder'] ?? '' ),
			'required'    => ! empty( $args['required'] ),
			'type'        => sanitize_key( (string) ( $args['type'] ?? 'text' ) ),
			'priority'    => (int) ( $args['priority'] ?? 0 ),
			'width'       => self::width( (array) ( $args['class'] ?? array() ) ),
		);
	}

	/**
	 * Width from WooCommerce row classes.
	 *
	 * @param string[] $classes Classes.
	 * @return string
	 */
	private static function width( array $classes ): string {
		if ( in_array( 'form-row-first', $classes, true ) ) {
			return 'first';
		}
		if ( in_array( 'form-row-last', $classes, true ) ) {
			return 'last';
		}
		return 'wide';
	}

	/**
	 * Places fields that are not yet configured next to the configured ones
	 * according to their WooCommerce priority.
	 *
	 * @param array<int, array<string, mixed>> $fields Fields.
	 * @return array<int, array<string, mixed>>
	 */
	private static function order_fresh( array $fields ): array {
		$configured = array_values(
			array_filter(
				$fields,
				static function ( $f ) {
					return empty( $f['fresh'] );
				}
			)
		);
		$fresh      = array_values(
			array_filter(
				$fields,
				static function ( $f ) {
					return ! empty( $f['fresh'] );
				}
			)
		);
		if ( empty( $configured ) ) {
			return $fresh;
		}
		foreach ( $fresh as $item ) {
			$priority = (int) ( $item['source']['priority'] ?? 0 );
			$pos      = count( $configured );
			foreach ( $configured as $i => $existing ) {
				$p = isset( $existing['source']['priority'] ) ? (int) $existing['source']['priority'] : PHP_INT_MAX;
				if ( $p > $priority ) {
					$pos = $i;
					break;
				}
			}
			array_splice( $configured, $pos, 0, array( $item ) );
		}
		return $configured;
	}
}
