<?php
/**
 * Field type registry.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Describes every field type the editor offers and how each one is rendered
 * in the classic checkout (WooCommerce form field type) and in the checkout
 * block (Additional Checkout Fields API type plus an optional enhancement).
 *
 * Add-ons register more types with the bwcf/field_types filter and render them
 * with the woocommerce_form_field_{wc_type} filter.
 */
class Types {

	/**
	 * Cached definitions.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static $types = null;

	/**
	 * All type definitions.
	 *
	 * Keys of a definition:
	 * - label:   Name shown in the editor.
	 * - group:   input, choice, date, special or display.
	 * - stores:  Whether the type stores a value.
	 * - options: Whether the type has a list of options.
	 * - wc_type: Type passed to woocommerce_form_field().
	 * - block:   Type registered in the checkout block, or an empty string when the type is not registered there.
	 * - enhance: Name of the browser enhancement applied to the block field, or an empty string.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		if ( null !== self::$types ) {
			return self::$types;
		}
		$date_block = class_exists( 'Automattic\\WooCommerce\\Blocks\\Domain\\Services\\CheckoutFieldTypes\\DateFieldType' ) ? 'date' : 'text';
		$types      = array(
			'text'          => self::def( __( 'Text', 'beziworld-checkout-fields-for-woocommerce' ), 'input', 'text', 'text' ),
			'textarea'      => self::def( __( 'Paragraph text (textarea)', 'beziworld-checkout-fields-for-woocommerce' ), 'input', 'textarea', 'text', 'textarea' ),
			'number'        => self::def( __( 'Number', 'beziworld-checkout-fields-for-woocommerce' ), 'input', 'number', 'text', 'number' ),
			'email'         => self::def( __( 'E-mail', 'beziworld-checkout-fields-for-woocommerce' ), 'input', 'email', 'text', 'email' ),
			'tel'           => self::def( __( 'Phone', 'beziworld-checkout-fields-for-woocommerce' ), 'input', 'tel', 'text', 'tel' ),
			'url'           => self::def( __( 'URL', 'beziworld-checkout-fields-for-woocommerce' ), 'input', 'url', 'text', 'url' ),
			'select'        => self::def( __( 'Select', 'beziworld-checkout-fields-for-woocommerce' ), 'choice', 'select', 'select', '', true ),
			'multiselect'   => self::def( __( 'Multi-select', 'beziworld-checkout-fields-for-woocommerce' ), 'choice', 'bwcf_multiselect', 'text', 'multicheckbox', true ),
			'radio'         => self::def( __( 'Radio buttons', 'beziworld-checkout-fields-for-woocommerce' ), 'choice', 'radio', 'select', '', true ),
			'checkbox'      => self::def( __( 'Checkbox', 'beziworld-checkout-fields-for-woocommerce' ), 'choice', 'checkbox', 'checkbox' ),
			'multicheckbox' => self::def( __( 'Multi-checkbox', 'beziworld-checkout-fields-for-woocommerce' ), 'choice', 'bwcf_multicheckbox', 'text', 'multicheckbox', true ),
			'date'          => self::def( __( 'Date', 'beziworld-checkout-fields-for-woocommerce' ), 'date', 'date', $date_block, 'text' === $date_block ? 'date' : '' ),
			'time'          => self::def( __( 'Time', 'beziworld-checkout-fields-for-woocommerce' ), 'date', 'time', 'text', 'time' ),
			'color'         => self::def( __( 'Colour', 'beziworld-checkout-fields-for-woocommerce' ), 'special', 'bwcf_color', 'text', 'color' ),
			'file'          => self::def( __( 'File upload', 'beziworld-checkout-fields-for-woocommerce' ), 'special', 'bwcf_file', 'text', 'file' ),
			'consent'       => self::def( __( 'Consent checkbox with link', 'beziworld-checkout-fields-for-woocommerce' ), 'special', 'checkbox', 'checkbox', 'consent' ),
			'hidden'        => self::def( __( 'Hidden value', 'beziworld-checkout-fields-for-woocommerce' ), 'special', 'hidden', '' ),
			'heading'       => self::def( __( 'Heading', 'beziworld-checkout-fields-for-woocommerce' ), 'display', 'bwcf_heading', '', '', false, false ),
			'paragraph'     => self::def( __( 'Information text', 'beziworld-checkout-fields-for-woocommerce' ), 'display', 'bwcf_paragraph', '', '', false, false ),
		);

		/**
		 * Filters the available field types.
		 *
		 * @param array<string, array<string, mixed>> $types Type id => definition (label, group, stores, options, wc_type, block, enhance).
		 */
		self::$types = (array) apply_filters( 'bwcf/field_types', $types );
		return self::$types;
	}

	/**
	 * Builds one definition.
	 *
	 * @param string $label   Label.
	 * @param string $group   Group.
	 * @param string $wc_type Classic form field type.
	 * @param string $block   Block API type, empty when not registered.
	 * @param string $enhance Block enhancement.
	 * @param bool   $options Has options.
	 * @param bool   $stores  Stores a value.
	 * @return array<string, mixed>
	 */
	private static function def( string $label, string $group, string $wc_type, string $block, string $enhance = '', bool $options = false, bool $stores = true ): array {
		return array(
			'label'   => $label,
			'group'   => $group,
			'stores'  => $stores,
			'options' => $options,
			'wc_type' => $wc_type,
			'block'   => $block,
			'enhance' => $enhance,
		);
	}

	/**
	 * One definition.
	 *
	 * @param string $type Type id.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $type ): ?array {
		$all = self::all();
		return $all[ $type ] ?? null;
	}

	/**
	 * Whether a type exists.
	 *
	 * @param string $type Type id.
	 * @return bool
	 */
	public static function exists( string $type ): bool {
		return null !== self::get( $type );
	}

	/**
	 * Whether a type stores a value.
	 *
	 * @param string $type Type id.
	 * @return bool
	 */
	public static function stores( string $type ): bool {
		$def = self::get( $type );
		return null !== $def && ! empty( $def['stores'] );
	}

	/**
	 * Whether a type holds several values.
	 *
	 * @param string $type Type id.
	 * @return bool
	 */
	public static function is_multi( string $type ): bool {
		return in_array( $type, array( 'multiselect', 'multicheckbox' ), true );
	}

	/**
	 * Whether a type has options.
	 *
	 * @param string $type Type id.
	 * @return bool
	 */
	public static function has_options( string $type ): bool {
		$def = self::get( $type );
		return null !== $def && ! empty( $def['options'] );
	}

	/**
	 * Clears the cache (after the locale changes).
	 */
	public static function flush(): void {
		self::$types = null;
	}
}
