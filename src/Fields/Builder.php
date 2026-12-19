<?php
/**
 * Conversion of configured fields into WooCommerce form fields.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Fields;

use Beziworld\CheckoutFields\Conditions\Evaluator;
use Beziworld\CheckoutFields\Config\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Applies a section of the configuration to an array of WooCommerce form
 * fields (as passed to woocommerce_billing_fields and similar filters).
 *
 * Core fields and fields of other plugins only receive the changes made in
 * the editor; fields the configuration does not mention are left exactly as
 * they are, so fields added later by other plugins keep working.
 */
class Builder {

	/**
	 * Width classes used by WooCommerce.
	 */
	private const WIDTHS = array(
		'wide'  => 'form-row-wide',
		'first' => 'form-row-first',
		'last'  => 'form-row-last',
	);

	/**
	 * Configuration.
	 *
	 * @var Repository
	 */
	private $repo;

	/**
	 * Creates the builder.
	 *
	 * @param Repository $repo Configuration.
	 */
	public function __construct( Repository $repo ) {
		$this->repo = $repo;
	}

	/**
	 * Applies one section to a set of form fields.
	 *
	 * @param string                              $section Section id.
	 * @param array<string, array<string, mixed>> $fields  Form fields.
	 * @param string                              $context checkout, account or admin.
	 * @param bool                                $customs Whether fields added in the editor are included.
	 * @return array<string, array<string, mixed>>
	 */
	public function apply( string $section, array $fields, string $context = 'checkout', bool $customs = true ): array {
		$config = $this->repo->section( $section );
		if ( null === $config ) {
			return $fields;
		}
		$priority = 0;
		foreach ( $config['fields'] as $field ) {
			$priority += 10;
			$key       = (string) $field['key'];
			if ( 'custom' !== $field['origin'] ) {
				if ( ! isset( $fields[ $key ] ) || ! is_array( $fields[ $key ] ) ) {
					continue;
				}
				if ( empty( $field['enabled'] ) ) {
					$replacement = $this->disabled_replacement( $key, $fields[ $key ] );
					if ( null === $replacement ) {
						unset( $fields[ $key ] );
					} else {
						$fields[ $key ] = $replacement;
					}
					continue;
				}
				$fields[ $key ] = $this->override( $field, $fields[ $key ], $priority );
				continue;
			}
			if ( ! $customs || empty( $field['enabled'] ) ) {
				continue;
			}
			if ( 'account' === $context && ( empty( $field['display']['account'] ) || ! Types::stores( (string) $field['type'] ) || Evaluator::depends_on_cart( $field ) || in_array( $field['type'], array( 'file', 'hidden' ), true ) ) ) {
				continue;
			}
			$fields[ $key ] = $this->custom( $field, $priority, $section );
		}
		return $fields;
	}

	/**
	 * Replacement of a disabled core field, or null to remove it.
	 *
	 * The country fields cannot simply disappear, because taxes and shipping
	 * zones need a country; they become hidden inputs with the store country.
	 *
	 * @param string               $key   Key.
	 * @param array<string, mixed> $field Field.
	 * @return array<string, mixed>|null
	 */
	private function disabled_replacement( string $key, array $field ): ?array {
		if ( ! in_array( $key, array( 'billing_country', 'shipping_country' ), true ) ) {
			return null;
		}
		$field['type']     = 'hidden';
		$field['required'] = false;
		$field['default']  = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_base_country() : '';
		$field['label']    = '';
		$field['class']    = array( 'bwcf-hidden-country' );
		return $field;
	}

	/**
	 * Applies editor changes to a core or third-party field.
	 *
	 * @param array<string, mixed> $config   Configured field.
	 * @param array<string, mixed> $field    Form field.
	 * @param int                  $priority Priority.
	 * @return array<string, mixed>
	 */
	public function override( array $config, array $field, int $priority ): array {
		if ( '' !== (string) $config['label'] ) {
			$field['label'] = Labels::label( $config );
		}
		if ( '' !== (string) $config['placeholder'] ) {
			$field['placeholder'] = Labels::text( (string) $config['placeholder'], $config['key'] . '.placeholder' );
		}
		if ( '' !== (string) $config['description'] ) {
			$field['description'] = Labels::text( (string) $config['description'], $config['key'] . '.description' );
		}
		if ( '' !== (string) $config['default'] ) {
			$field['default'] = Labels::text( (string) $config['default'], $config['key'] . '.default' );
		}
		if ( ! empty( $config['required'] ) !== self::default_required( (string) $config['key'], $field ) ) {
			$field['required'] = ! empty( $config['required'] );
		}
		$field['priority'] = $priority;
		$field['class']    = $this->classes( $config, isset( $field['class'] ) ? (array) $field['class'] : array() );
		if ( '' !== (string) $config['validation']['rule'] && in_array( $config['validation']['rule'], array( 'email', 'phone', 'postcode' ), true ) ) {
			$field['validate']   = isset( $field['validate'] ) ? (array) $field['validate'] : array();
			$field['validate'][] = $config['validation']['rule'];
			$field['validate']   = array_values( array_unique( $field['validate'] ) );
		}
		$field['bwcf'] = $config['key'];
		return $field;
	}

	/**
	 * Required flag WooCommerce gives a field before country rules: the
	 * default address field for core fields, the incoming value otherwise.
	 * A configured value equal to it is not applied, so country specific
	 * rules (for example an optional postcode) keep working.
	 *
	 * @param string               $key   Field key.
	 * @param array<string, mixed> $field Incoming form field.
	 * @return bool
	 */
	private static function default_required( string $key, array $field ): bool {
		static $defaults = null;
		if ( null === $defaults ) {
			$defaults = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_default_address_fields() : array();
		}
		foreach ( array( 'billing_', 'shipping_' ) as $prefix ) {
			if ( 0 === strpos( $key, $prefix ) && isset( $defaults[ substr( $key, strlen( $prefix ) ) ] ) ) {
				return ! empty( $defaults[ substr( $key, strlen( $prefix ) ) ]['required'] );
			}
		}
		return ! empty( $field['required'] );
	}

	/**
	 * Builds a form field for a field added in the editor.
	 *
	 * @param array<string, mixed> $config   Configured field.
	 * @param int                  $priority Priority.
	 * @param string               $section  Section id.
	 * @return array<string, mixed>
	 */
	public function custom( array $config, int $priority, string $section ): array {
		$type = (string) $config['type'];
		$def  = Types::get( $type );
		$args = array(
			'type'              => null === $def ? 'text' : (string) $def['wc_type'],
			'label'             => Labels::label( $config ),
			'placeholder'       => Labels::text( (string) $config['placeholder'], $config['key'] . '.placeholder' ),
			'description'       => Labels::text( (string) $config['description'], $config['key'] . '.description' ),
			'required'          => ! empty( $config['required'] ),
			'class'             => $this->classes( $config, array() ),
			'input_class'       => array( 'bwcf-input' ),
			'default'           => Labels::text( (string) $config['default'], $config['key'] . '.default' ),
			'priority'          => $priority,
			'autocomplete'      => 'off',
			'custom_attributes' => array(),
			'validate'          => array(),
			'bwcf'              => $config['key'],
			'bwcf_field'        => $config,
			'bwcf_section'      => $section,
		);
		$v = $config['validation'];
		if ( (int) $v['max_length'] > 0 && in_array( $type, array( 'text', 'textarea', 'tel', 'email', 'url' ), true ) ) {
			$args['maxlength'] = (int) $v['max_length'];
		}
		if ( (int) $v['min_length'] > 0 && in_array( $type, array( 'text', 'textarea', 'tel', 'email', 'url' ), true ) ) {
			$args['minlength'] = (int) $v['min_length'];
		}
		if ( 'number' === $type ) {
			if ( '' !== $v['min'] ) {
				$args['custom_attributes']['min'] = $v['min'];
			}
			if ( '' !== $v['max'] ) {
				$args['custom_attributes']['max'] = $v['max'];
			}
			$args['custom_attributes']['step'] = 'any';
		}
		if ( 'date' === $type ) {
			if ( '' !== $v['min'] ) {
				$args['custom_attributes']['min'] = \Beziworld\CheckoutFields\Validation\Validator::relative_date( (string) $v['min'] );
			}
			if ( '' !== $v['max'] ) {
				$args['custom_attributes']['max'] = \Beziworld\CheckoutFields\Validation\Validator::relative_date( (string) $v['max'] );
			}
		}
		if ( 'email' === $type ) {
			$args['validate'][] = 'email';
		}
		if ( 'tel' === $type ) {
			$args['validate'][] = 'phone';
		}
		if ( 'postcode' === $v['rule'] ) {
			$args['validate'][] = 'postcode';
		}
		if ( '' !== (string) $v['rule'] ) {
			$args['custom_attributes']['data-bwcf-rule'] = (string) $v['rule'];
		}
		if ( Types::has_options( $type ) ) {
			$options = array();
			if ( 'select' === $type ) {
				$options[''] = '' !== $args['placeholder'] ? $args['placeholder'] : __( 'Choose an option', 'beziworld-checkout-fields-for-woocommerce' );
			}
			foreach ( $config['options'] as $option ) {
				$options[ (string) $option['value'] ] = Labels::option( $config, $option ) . self::price_suffix( $config, (float) $option['price'] );
			}
			$args['options'] = $options;
		}
		if ( in_array( $type, array( 'checkbox', 'consent' ), true ) ) {
			$args['checked_value'] = '1';
			$args['default']       = '1' === (string) $config['default'] ? '1' : '';
			if ( 'consent' === $type ) {
				$args['label'] = self::consent_label( $config );
			}
		}
		if ( 'hidden' === $type ) {
			$args['label']    = '';
			$args['required'] = false;
		}
		if ( 'textarea' === $type ) {
			$args['custom_attributes']['rows'] = 3;
		}

		/**
		 * Filters the WooCommerce form field built for a configured field.
		 *
		 * @param array<string, mixed> $args    woocommerce_form_field() arguments.
		 * @param array<string, mixed> $config  Configured field.
		 * @param string               $section Section id.
		 */
		return (array) apply_filters( 'bwcf/form_field', $args, $config, $section );
	}

	/**
	 * Row classes of a field.
	 *
	 * @param array<string, mixed> $config  Configured field.
	 * @param string[]             $classes Existing classes.
	 * @return string[]
	 */
	private function classes( array $config, array $classes ): array {
		$classes   = array_values( array_diff( $classes, array_values( self::WIDTHS ) ) );
		$classes[] = self::WIDTHS[ $config['width'] ] ?? 'form-row-wide';
		$classes[] = 'bwcf-row';
		$classes[] = 'bwcf-type-' . sanitize_html_class( (string) $config['type'] );
		if ( Evaluator::has_rules( $config ) ) {
			$classes[] = 'bwcf-conditional';
		}
		if ( self::has_fee( $config ) ) {
			$classes[] = 'update_totals_on_change';
		}
		if ( '' !== (string) $config['class'] ) {
			$classes = array_merge( $classes, explode( ' ', (string) $config['class'] ) );
		}
		return array_values( array_unique( array_filter( $classes ) ) );
	}

	/**
	 * Whether a field adds a fee.
	 *
	 * @param array<string, mixed> $config Field.
	 * @return bool
	 */
	public static function has_fee( array $config ): bool {
		if ( ! empty( $config['fee']['enabled'] ) ) {
			return true;
		}
		foreach ( (array) $config['options'] as $option ) {
			if ( 0.0 !== (float) ( $option['price'] ?? 0 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Price shown after an option label.
	 *
	 * @param array<string, mixed> $config Field.
	 * @param float                $price  Option price.
	 * @return string
	 */
	public static function price_suffix( array $config, float $price ): string {
		if ( 0.0 === $price ) {
			return '';
		}
		if ( 'percent' === $config['fee']['mode'] ) {
			return ' (' . ( $price > 0 ? '+' : '' ) . wc_format_localized_decimal( (string) $price ) . '%)';
		}
		return ' (' . ( $price > 0 ? '+' : '' ) . html_entity_decode( wp_strip_all_tags( wc_price( $price ) ), ENT_QUOTES, 'UTF-8' ) . ')';
	}

	/**
	 * Label of a consent checkbox with the link.
	 *
	 * @param array<string, mixed> $config Field.
	 * @return string HTML.
	 */
	public static function consent_label( array $config ): string {
		$label = Labels::label( $config );
		$url   = (string) $config['consent']['url'];
		if ( '' === $url ) {
			return $label;
		}
		$text = Labels::text( (string) $config['consent']['link_text'], $config['key'] . '.link_text' );
		if ( '' === $text ) {
			$text = __( 'Read more', 'beziworld-checkout-fields-for-woocommerce' );
		}
		return $label . ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $text ) . '</a>';
	}
}
