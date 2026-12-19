<?php
/**
 * Configuration schema and sanitisation.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Config;

use Beziworld\CheckoutFields\Fields\Types;

defined( 'ABSPATH' ) || exit;

/**
 * Defines the shape of the configuration and turns any input (editor, REST,
 * JSON import, WP-CLI) into a valid configuration. Unknown keys are dropped,
 * every string is sanitised and every enumerated value is checked.
 *
 * Configuration shape:
 *
 *     array(
 *         'version'  => 1,
 *         'sections' => array(
 *             'billing'  => array( 'id', 'label', 'custom' => false, 'fields' => array( ... ) ),
 *             'shipping' => ...,
 *             'order'    => ...,
 *             'my_extra' => array( 'id', 'label', 'custom' => true, 'position', 'show_title', 'block_location', 'fields' ),
 *         ),
 *     )
 */
class Schema {

	public const VERSION = 1;

	/**
	 * Maximum number of fields in one section.
	 */
	public const MAX_FIELDS = 120;

	/**
	 * Core sections.
	 *
	 * @return array<string, string> Id => label.
	 */
	public static function core_sections(): array {
		return array(
			'billing'  => __( 'Billing', 'beziworld-checkout-fields-for-woocommerce' ),
			'shipping' => __( 'Shipping', 'beziworld-checkout-fields-for-woocommerce' ),
			'order'    => __( 'Order (additional information)', 'beziworld-checkout-fields-for-woocommerce' ),
		);
	}

	/**
	 * Positions of custom sections on the classic checkout.
	 *
	 * @return array<string, string> Action hook => label.
	 */
	public static function positions(): array {
		$positions = array(
			'woocommerce_checkout_before_customer_details'  => __( 'Before customer details', 'beziworld-checkout-fields-for-woocommerce' ),
			'woocommerce_before_checkout_billing_form'      => __( 'Before billing fields', 'beziworld-checkout-fields-for-woocommerce' ),
			'woocommerce_after_checkout_billing_form'       => __( 'After billing fields', 'beziworld-checkout-fields-for-woocommerce' ),
			'woocommerce_before_checkout_shipping_form'     => __( 'Before shipping fields', 'beziworld-checkout-fields-for-woocommerce' ),
			'woocommerce_after_checkout_shipping_form'      => __( 'After shipping fields', 'beziworld-checkout-fields-for-woocommerce' ),
			'woocommerce_before_order_notes'                => __( 'Before order notes', 'beziworld-checkout-fields-for-woocommerce' ),
			'woocommerce_after_order_notes'                 => __( 'After order notes', 'beziworld-checkout-fields-for-woocommerce' ),
			'woocommerce_checkout_after_customer_details'   => __( 'After customer details', 'beziworld-checkout-fields-for-woocommerce' ),
			'woocommerce_checkout_before_order_review'      => __( 'Before the order review', 'beziworld-checkout-fields-for-woocommerce' ),
			'woocommerce_review_order_before_payment'       => __( 'Before payment methods', 'beziworld-checkout-fields-for-woocommerce' ),
			'woocommerce_review_order_before_submit'        => __( 'Before the place order button', 'beziworld-checkout-fields-for-woocommerce' ),
			'woocommerce_review_order_after_submit'         => __( 'After the place order button', 'beziworld-checkout-fields-for-woocommerce' ),
		);

		/**
		 * Filters the classic checkout positions available to custom sections.
		 *
		 * @param array<string, string> $positions Action hook => label.
		 */
		return (array) apply_filters( 'bwcf/section_positions', $positions );
	}

	/**
	 * Positions that are refreshed by the order review AJAX request. Fields
	 * placed there are re-rendered on every update, so their posted values
	 * must be restored from the request.
	 *
	 * @return string[]
	 */
	public static function review_positions(): array {
		return array( 'woocommerce_review_order_before_payment', 'woocommerce_review_order_before_submit', 'woocommerce_review_order_after_submit' );
	}

	/**
	 * Validation rules.
	 *
	 * @return array<string, string> Rule => label.
	 */
	public static function validation_rules(): array {
		$rules = array(
			''         => __( 'None', 'beziworld-checkout-fields-for-woocommerce' ),
			'email'    => __( 'E-mail address', 'beziworld-checkout-fields-for-woocommerce' ),
			'phone'    => __( 'Phone number', 'beziworld-checkout-fields-for-woocommerce' ),
			'postcode' => __( 'Postcode of the selected country', 'beziworld-checkout-fields-for-woocommerce' ),
			'nip'      => __( 'Polish NIP (tax number, checksum)', 'beziworld-checkout-fields-for-woocommerce' ),
			'pesel'    => __( 'Polish PESEL (checksum and date)', 'beziworld-checkout-fields-for-woocommerce' ),
			'regon'    => __( 'Polish REGON (9 or 14 digits, checksum)', 'beziworld-checkout-fields-for-woocommerce' ),
			'vat_eu'   => __( 'EU VAT number format', 'beziworld-checkout-fields-for-woocommerce' ),
			'digits'   => __( 'Digits only', 'beziworld-checkout-fields-for-woocommerce' ),
			'letters'  => __( 'Letters only', 'beziworld-checkout-fields-for-woocommerce' ),
			'regex'    => __( 'Custom regular expression', 'beziworld-checkout-fields-for-woocommerce' ),
		);

		/**
		 * Filters the validation rules offered in the editor. Implement an added
		 * rule with the bwcf/validate/{rule} filter.
		 *
		 * @param array<string, string> $rules Rule => label.
		 */
		return (array) apply_filters( 'bwcf/validation_rules', $rules );
	}

	/**
	 * Condition rule types.
	 *
	 * @return array<string, string> Type => label.
	 */
	public static function condition_types(): array {
		$types = array(
			'field'           => __( 'Another field', 'beziworld-checkout-fields-for-woocommerce' ),
			'product'         => __( 'Product in the cart', 'beziworld-checkout-fields-for-woocommerce' ),
			'category'        => __( 'Product category in the cart', 'beziworld-checkout-fields-for-woocommerce' ),
			'cart_total'      => __( 'Cart total', 'beziworld-checkout-fields-for-woocommerce' ),
			'shipping_method' => __( 'Shipping method', 'beziworld-checkout-fields-for-woocommerce' ),
			'payment_method'  => __( 'Payment method', 'beziworld-checkout-fields-for-woocommerce' ),
			'country'         => __( 'Country', 'beziworld-checkout-fields-for-woocommerce' ),
			'role'            => __( 'User role', 'beziworld-checkout-fields-for-woocommerce' ),
		);

		/**
		 * Filters the condition types. Evaluate an added type with the
		 * bwcf/condition/{type} filter.
		 *
		 * @param array<string, string> $types Type => label.
		 */
		return (array) apply_filters( 'bwcf/condition_types', $types );
	}

	/**
	 * Condition operators.
	 *
	 * @return array<string, string> Operator => label.
	 */
	public static function operators(): array {
		return array(
			'is'        => __( 'is', 'beziworld-checkout-fields-for-woocommerce' ),
			'is_not'    => __( 'is not', 'beziworld-checkout-fields-for-woocommerce' ),
			'in'        => __( 'is one of', 'beziworld-checkout-fields-for-woocommerce' ),
			'not_in'    => __( 'is none of', 'beziworld-checkout-fields-for-woocommerce' ),
			'empty'     => __( 'is empty', 'beziworld-checkout-fields-for-woocommerce' ),
			'not_empty' => __( 'is not empty', 'beziworld-checkout-fields-for-woocommerce' ),
			'contains'  => __( 'contains', 'beziworld-checkout-fields-for-woocommerce' ),
			'checked'   => __( 'is checked', 'beziworld-checkout-fields-for-woocommerce' ),
			'unchecked' => __( 'is not checked', 'beziworld-checkout-fields-for-woocommerce' ),
			'gte'       => __( 'is at least', 'beziworld-checkout-fields-for-woocommerce' ),
			'lte'       => __( 'is at most', 'beziworld-checkout-fields-for-woocommerce' ),
		);
	}

	/**
	 * Default values of a field.
	 *
	 * @return array<string, mixed>
	 */
	public static function field_defaults(): array {
		return array(
			'key'         => '',
			'type'        => 'text',
			'origin'      => 'custom',
			'enabled'     => true,
			'label'       => '',
			'placeholder' => '',
			'description' => '',
			'content'     => '',
			'default'     => '',
			'required'    => false,
			'width'       => 'wide',
			'class'       => '',
			'options'     => array(),
			'validation'  => array(
				'rule'       => '',
				'pattern'    => '',
				'min_length' => 0,
				'max_length' => 0,
				'min'        => '',
				'max'        => '',
				'message'    => '',
			),
			'conditions'  => array(
				'action' => 'show',
				'match'  => 'all',
				'rules'  => array(),
			),
			'fee'         => array(
				'enabled' => false,
				'label'   => '',
				'mode'    => 'fixed',
				'amount'  => 0,
				'taxable' => false,
			),
			'display'     => array(
				'admin'     => true,
				'emails'    => true,
				'thankyou'  => true,
				'account'   => true,
				'user_meta' => false,
			),
			'file'        => array(
				'max_mb' => 5,
				'types'  => array( 'jpg', 'png', 'pdf' ),
			),
			'consent'     => array(
				'url'       => '',
				'link_text' => '',
			),
			'block'       => array(
				'location' => 'auto',
			),
		);
	}

	/**
	 * File extensions that may be accepted, with the MIME types their content may have.
	 *
	 * @return array<string, string[]>
	 */
	public static function file_types(): array {
		$types = array(
			'jpg'  => array( 'image/jpeg' ),
			'png'  => array( 'image/png' ),
			'gif'  => array( 'image/gif' ),
			'webp' => array( 'image/webp' ),
			'pdf'  => array( 'application/pdf' ),
			'txt'  => array( 'text/plain' ),
			'csv'  => array( 'text/plain', 'text/csv', 'application/csv' ),
			'doc'  => array( 'application/msword', 'application/vnd.ms-office', 'application/octet-stream' ),
			'docx' => array( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip' ),
			'xlsx' => array( 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip' ),
			'odt'  => array( 'application/vnd.oasis.opendocument.text', 'application/zip' ),
			'zip'  => array( 'application/zip', 'application/x-zip-compressed' ),
		);

		/**
		 * Filters the file extensions a file field may accept, with the MIME
		 * types detected from the file content that are accepted for each one.
		 * Executable and markup formats (php, html, svg, js) are never accepted.
		 *
		 * @param array<string, string[]> $types Extension => MIME types.
		 */
		$types = (array) apply_filters( 'bwcf/file_types', $types );
		foreach ( array( 'php', 'phtml', 'php3', 'php4', 'php5', 'phar', 'html', 'htm', 'svg', 'svgz', 'js', 'exe', 'sh', 'xml', 'htaccess' ) as $blocked ) {
			unset( $types[ $blocked ] );
		}
		return $types;
	}

	/**
	 * Empty configuration with the three core sections.
	 *
	 * @return array<string, mixed>
	 */
	public static function empty_config(): array {
		$sections = array();
		foreach ( self::core_sections() as $id => $label ) {
			$sections[ $id ] = array(
				'id'     => $id,
				'label'  => '',
				'custom' => false,
				'fields' => array(),
			);
		}
		return array(
			'version'  => self::VERSION,
			'sections' => $sections,
		);
	}

	/**
	 * Sanitises a whole configuration.
	 *
	 * @param mixed    $raw    Input.
	 * @param string[] $errors Collected problems (passed by reference).
	 * @return array<string, mixed>
	 */
	public static function sanitize( $raw, array &$errors = array() ): array {
		$config = self::empty_config();
		if ( ! is_array( $raw ) ) {
			$errors[] = __( 'The configuration is not an object.', 'beziworld-checkout-fields-for-woocommerce' );
			return $config;
		}
		$sections = isset( $raw['sections'] ) && is_array( $raw['sections'] ) ? $raw['sections'] : array();
		$seen     = array();
		$custom   = 0;
		foreach ( $sections as $section_key => $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}
			$id = sanitize_key( (string) ( $section['id'] ?? $section_key ) );
			if ( '' === $id ) {
				continue;
			}
			$is_core = array_key_exists( $id, self::core_sections() );
			if ( ! $is_core ) {
				if ( ++$custom > 30 ) {
					$errors[] = __( 'Only 30 custom sections are allowed; the rest was ignored.', 'beziworld-checkout-fields-for-woocommerce' );
					break;
				}
				if ( in_array( $id, array( 'account', 'bwcf' ), true ) ) {
					$id = 'section_' . $id;
				}
			}
			$clean = array(
				'id'     => $id,
				'label'  => sanitize_text_field( (string) ( $section['label'] ?? '' ) ),
				'custom' => ! $is_core,
				'fields' => array(),
			);
			if ( ! $is_core ) {
				$position                = (string) ( $section['position'] ?? '' );
				$clean['position']       = array_key_exists( $position, self::positions() ) ? $position : 'woocommerce_after_order_notes';
				$clean['show_title']     = ! isset( $section['show_title'] ) || ! empty( $section['show_title'] );
				$clean['block_location'] = 'contact' === ( $section['block_location'] ?? '' ) ? 'contact' : 'order';
				if ( '' === $clean['label'] ) {
					$clean['label'] = __( 'Additional section', 'beziworld-checkout-fields-for-woocommerce' );
				}
			}
			$fields = isset( $section['fields'] ) && is_array( $section['fields'] ) ? array_values( $section['fields'] ) : array();
			if ( count( $fields ) > self::MAX_FIELDS ) {
				/* translators: %d: maximum number of fields. */
				$errors[] = sprintf( __( 'A section can hold at most %d fields; the rest was ignored.', 'beziworld-checkout-fields-for-woocommerce' ), self::MAX_FIELDS );
				$fields   = array_slice( $fields, 0, self::MAX_FIELDS );
			}
			foreach ( $fields as $field ) {
				$field = self::sanitize_field( $field, $id, $errors );
				if ( null === $field ) {
					continue;
				}
				if ( isset( $seen[ $field['key'] ] ) ) {
					/* translators: %s: field name. */
					$errors[] = sprintf( __( 'The field name %s is used twice; the second field was ignored.', 'beziworld-checkout-fields-for-woocommerce' ), $field['key'] );
					continue;
				}
				$seen[ $field['key'] ] = true;
				$clean['fields'][]     = $field;
			}
			$config['sections'][ $id ] = $clean;
		}
		self::check_references( $config, $errors );
		return $config;
	}

	/**
	 * Removes condition rules that point at fields which do not exist.
	 *
	 * @param array<string, mixed> $config Configuration (by reference).
	 * @param string[]             $errors Problems.
	 */
	private static function check_references( array &$config, array &$errors ): void {
		$keys = array();
		foreach ( $config['sections'] as $section ) {
			foreach ( $section['fields'] as $field ) {
				$keys[ $field['key'] ] = true;
			}
		}
		foreach ( $config['sections'] as $sid => $section ) {
			foreach ( $section['fields'] as $index => $field ) {
				$rules = array();
				foreach ( $field['conditions']['rules'] as $rule ) {
					if ( 'field' === $rule['type'] && ( ! isset( $keys[ $rule['field'] ] ) || $rule['field'] === $field['key'] ) ) {
						/* translators: 1: field name, 2: referenced field name. */
						$errors[] = sprintf( __( 'A condition of %1$s refers to the unknown field %2$s and was removed.', 'beziworld-checkout-fields-for-woocommerce' ), $field['key'], $rule['field'] );
						continue;
					}
					$rules[] = $rule;
				}
				$config['sections'][ $sid ]['fields'][ $index ]['conditions']['rules'] = $rules;
			}
		}
	}

	/**
	 * Sanitises one field.
	 *
	 * @param mixed    $raw     Input.
	 * @param string   $section Section id.
	 * @param string[] $errors  Problems.
	 * @return array<string, mixed>|null Null when the field is unusable.
	 */
	public static function sanitize_field( $raw, string $section, array &$errors = array() ): ?array {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$d   = self::field_defaults();
		$key = self::sanitize_name( (string) ( $raw['key'] ?? '' ) );
		if ( '' === $key ) {
			$errors[] = __( 'A field without a valid name was ignored. Names may contain lower case letters, digits and underscores.', 'beziworld-checkout-fields-for-woocommerce' );
			return null;
		}
		$origin = in_array( $raw['origin'] ?? '', array( 'core', 'external', 'custom' ), true ) ? $raw['origin'] : 'custom';
		$type   = (string) ( $raw['type'] ?? 'text' );
		if ( 'custom' === $origin && ! Types::exists( $type ) ) {
			/* translators: 1: field type, 2: field name. */
			$errors[] = sprintf( __( 'Unknown field type %1$s of %2$s; it was changed to text.', 'beziworld-checkout-fields-for-woocommerce' ), $type, $key );
			$type     = 'text';
		}
		if ( 'custom' !== $origin ) {
			$type = sanitize_key( $type );
		}
		if ( 'custom' === $origin && in_array( $key, self::reserved_names(), true ) ) {
			/* translators: %s: field name. */
			$errors[] = sprintf( __( 'The name %s is reserved by WooCommerce; the field was ignored.', 'beziworld-checkout-fields-for-woocommerce' ), $key );
			return null;
		}

		$field = array(
			'key'         => $key,
			'type'        => $type,
			'origin'      => $origin,
			'enabled'     => ! isset( $raw['enabled'] ) || self::bool( $raw['enabled'] ),
			'label'       => self::kses_inline( (string) ( $raw['label'] ?? '' ) ),
			'placeholder' => sanitize_text_field( (string) ( $raw['placeholder'] ?? '' ) ),
			'description' => self::kses_inline( (string) ( $raw['description'] ?? '' ) ),
			'content'     => wp_kses_post( (string) ( $raw['content'] ?? '' ) ),
			'default'     => sanitize_textarea_field( (string) ( is_scalar( $raw['default'] ?? '' ) ? ( $raw['default'] ?? '' ) : '' ) ),
			'required'    => self::bool( $raw['required'] ?? false ),
			'width'       => in_array( $raw['width'] ?? '', array( 'wide', 'first', 'last' ), true ) ? $raw['width'] : 'wide',
			'class'       => self::classes( (string) ( $raw['class'] ?? '' ) ),
			'options'     => array(),
			'validation'  => $d['validation'],
			'conditions'  => $d['conditions'],
			'fee'         => $d['fee'],
			'display'     => $d['display'],
			'file'        => $d['file'],
			'consent'     => $d['consent'],
			'block'       => $d['block'],
		);

		if ( Types::has_options( $type ) || ( 'custom' !== $origin && ! empty( $raw['options'] ) ) ) {
			$field['options'] = self::sanitize_options( $raw['options'] ?? array() );
			if ( 'custom' === $origin && empty( $field['options'] ) ) {
				/* translators: %s: field name. */
				$errors[] = sprintf( __( 'The choice field %s has no options yet.', 'beziworld-checkout-fields-for-woocommerce' ), $key );
			}
		}

		$v = isset( $raw['validation'] ) && is_array( $raw['validation'] ) ? $raw['validation'] : array();
		$rule = (string) ( $v['rule'] ?? '' );
		$field['validation'] = array(
			'rule'       => array_key_exists( $rule, self::validation_rules() ) ? $rule : '',
			'pattern'    => self::pattern( (string) ( $v['pattern'] ?? '' ), $key, $errors ),
			'min_length' => min( 10000, absint( $v['min_length'] ?? 0 ) ),
			'max_length' => min( 10000, absint( $v['max_length'] ?? 0 ) ),
			'min'        => self::limit( $v['min'] ?? '' ),
			'max'        => self::limit( $v['max'] ?? '' ),
			'message'    => sanitize_text_field( (string) ( $v['message'] ?? '' ) ),
		);
		if ( 'regex' === $field['validation']['rule'] && '' === $field['validation']['pattern'] ) {
			$field['validation']['rule'] = '';
		}

		$c = isset( $raw['conditions'] ) && is_array( $raw['conditions'] ) ? $raw['conditions'] : array();
		$field['conditions'] = array(
			'action' => in_array( $c['action'] ?? '', array( 'show', 'hide', 'require' ), true ) ? $c['action'] : 'show',
			'match'  => 'any' === ( $c['match'] ?? '' ) ? 'any' : 'all',
			'rules'  => self::sanitize_rules( $c['rules'] ?? array() ),
		);

		$f = isset( $raw['fee'] ) && is_array( $raw['fee'] ) ? $raw['fee'] : array();
		$field['fee'] = array(
			'enabled' => self::bool( $f['enabled'] ?? false ) && Types::stores( $type ),
			'label'   => sanitize_text_field( (string) ( $f['label'] ?? '' ) ),
			'mode'    => 'percent' === ( $f['mode'] ?? '' ) ? 'percent' : 'fixed',
			'amount'  => self::amount( $f['amount'] ?? 0 ),
			'taxable' => self::bool( $f['taxable'] ?? false ),
		);

		$dp = isset( $raw['display'] ) && is_array( $raw['display'] ) ? $raw['display'] : array();
		foreach ( array_keys( $d['display'] ) as $flag ) {
			$field['display'][ $flag ] = array_key_exists( $flag, $dp ) ? self::bool( $dp[ $flag ] ) : $d['display'][ $flag ];
		}

		$fl = isset( $raw['file'] ) && is_array( $raw['file'] ) ? $raw['file'] : array();
		$allowed = array_keys( self::file_types() );
		$types   = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $fl['types'] ?? $d['file']['types'] ) ), $allowed ) );
		$field['file'] = array(
			'max_mb' => max( 0.1, min( 64.0, round( (float) ( $fl['max_mb'] ?? 5 ), 1 ) ) ),
			'types'  => empty( $types ) ? $d['file']['types'] : $types,
		);

		$cs = isset( $raw['consent'] ) && is_array( $raw['consent'] ) ? $raw['consent'] : array();
		$field['consent'] = array(
			'url'       => esc_url_raw( (string) ( $cs['url'] ?? '' ) ),
			'link_text' => sanitize_text_field( (string) ( $cs['link_text'] ?? '' ) ),
		);

		$b = isset( $raw['block'] ) && is_array( $raw['block'] ) ? $raw['block'] : array();
		$field['block'] = array(
			'location' => in_array( $b['location'] ?? '', array( 'auto', 'contact', 'address', 'order' ), true ) ? $b['location'] : 'auto',
		);

		if ( 'custom' === $origin && '' === trim( wp_strip_all_tags( $field['label'] ) ) && ! in_array( $type, array( 'hidden', 'paragraph' ), true ) ) {
			$field['label'] = $key;
		}

		/**
		 * Filters one sanitised field of the configuration.
		 *
		 * @param array<string, mixed> $field   Sanitised field.
		 * @param array<string, mixed> $raw     Input.
		 * @param string               $section Section id.
		 */
		return (array) apply_filters( 'bwcf/sanitize_field', $field, $raw, $section );
	}

	/**
	 * Names WooCommerce uses outside the address forms.
	 *
	 * @return string[]
	 */
	public static function reserved_names(): array {
		return array( 'terms', 'createaccount', 'payment_method', 'shipping_method', 'ship_to_different_address', 'woocommerce_checkout_update_totals', 'post_data', 'action', 'security', 'account_username', 'account_password', 'order_comments', 'customer_note', 'billing', 'shipping', 'order' );
	}

	/**
	 * Field name: lower case letters, digits and underscores, max 60 characters.
	 *
	 * @param string $name Input.
	 * @return string
	 */
	public static function sanitize_name( string $name ): string {
		$name = strtolower( trim( $name ) );
		$name = (string) preg_replace( '/[^a-z0-9_]/', '', $name );
		$name = ltrim( $name, '_0123456789' );
		return substr( $name, 0, 60 );
	}

	/**
	 * Options of a choice field.
	 *
	 * @param mixed $raw Input.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize_options( $raw ): array {
		$out  = array();
		$seen = array();
		if ( is_string( $raw ) ) {
			$lines = preg_split( '/\r\n|\r|\n/', $raw );
			$raw   = array();
			foreach ( (array) $lines as $line ) {
				$parts = explode( ':', (string) $line, 2 );
				$raw[] = 2 === count( $parts ) ? array(
					'value' => $parts[0],
					'label' => $parts[1],
				) : array(
					'value' => $line,
					'label' => $line,
				);
			}
		}
		foreach ( (array) $raw as $option ) {
			if ( ! is_array( $option ) ) {
				continue;
			}
			// Commas separate the values of multi-value fields, so they cannot be part of a value.
			$value = trim( str_replace( ',', '', sanitize_text_field( (string) ( $option['value'] ?? '' ) ) ) );
			$label = sanitize_text_field( (string) ( $option['label'] ?? $value ) );
			if ( '' === $value ) {
				$value = sanitize_title( $label );
			}
			if ( '' === $value || isset( $seen[ $value ] ) || count( $out ) >= 200 ) {
				continue;
			}
			$seen[ $value ] = true;
			$out[]          = array(
				'value' => substr( $value, 0, 190 ),
				'label' => '' === $label ? $value : $label,
				'price' => self::amount( $option['price'] ?? 0 ),
			);
		}
		return $out;
	}

	/**
	 * Condition rules.
	 *
	 * @param mixed $raw Input.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize_rules( $raw ): array {
		$out = array();
		foreach ( (array) $raw as $rule ) {
			if ( ! is_array( $rule ) || count( $out ) >= 20 ) {
				continue;
			}
			$type = (string) ( $rule['type'] ?? '' );
			if ( ! array_key_exists( $type, self::condition_types() ) ) {
				continue;
			}
			$operator = (string) ( $rule['operator'] ?? 'is' );
			if ( ! array_key_exists( $operator, self::operators() ) ) {
				$operator = 'is';
			}
			$values = $rule['value'] ?? array();
			if ( is_string( $values ) ) {
				$values = '' === trim( $values ) ? array() : array_map( 'trim', explode( ',', $values ) );
			}
			$values = array_values(
				array_filter(
					array_map(
						static function ( $v ) {
							return is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
						},
						(array) $values
					),
					'strlen'
				)
			);
			$out[] = array(
				'type'     => $type,
				'field'    => 'field' === $type ? self::sanitize_name( (string) ( $rule['field'] ?? '' ) ) : '',
				'scope'    => 'shipping' === ( $rule['scope'] ?? '' ) ? 'shipping' : 'billing',
				'operator' => $operator,
				'value'    => array_slice( $values, 0, 200 ),
			);
		}
		return $out;
	}

	/**
	 * Custom regular expression without delimiters; invalid ones are dropped.
	 *
	 * @param string   $pattern Pattern.
	 * @param string   $key     Field name for messages.
	 * @param string[] $errors  Problems.
	 * @return string
	 */
	public static function pattern( string $pattern, string $key, array &$errors ): string {
		$pattern = trim( $pattern );
		if ( '' === $pattern ) {
			return '';
		}
		if ( strlen( $pattern ) > 500 || false === @preg_match( self::delimit( $pattern ), '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Testing a user supplied pattern.
			/* translators: %s: field name. */
			$errors[] = sprintf( __( 'The regular expression of %s is not valid and was removed.', 'beziworld-checkout-fields-for-woocommerce' ), $key );
			return '';
		}
		return $pattern;
	}

	/**
	 * Wraps a pattern in delimiters with the Unicode flag.
	 *
	 * @param string $pattern Pattern without delimiters.
	 * @return string
	 */
	public static function delimit( string $pattern ): string {
		return '~' . str_replace( '~', '\\~', $pattern ) . '~u';
	}

	/**
	 * Inline HTML allowed in labels and descriptions (links and emphasis).
	 *
	 * @param string $value Input.
	 * @return string
	 */
	public static function kses_inline( string $value ): string {
		return trim(
			wp_kses(
				$value,
				array(
					'a'      => array(
						'href'   => true,
						'target' => true,
						'rel'    => true,
					),
					'strong' => array(),
					'em'     => array(),
					'b'      => array(),
					'i'      => array(),
					'br'     => array(),
					'span'   => array( 'class' => true ),
				)
			)
		);
	}

	/**
	 * CSS class list.
	 *
	 * @param string $value Input.
	 * @return string
	 */
	public static function classes( string $value ): string {
		$classes = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', $value ) ? preg_split( '/\s+/', $value ) : array() ) );
		return implode( ' ', array_slice( array_unique( $classes ), 0, 10 ) );
	}

	/**
	 * Boolean from form, JSON or CLI input.
	 *
	 * @param mixed $value Input.
	 * @return bool
	 */
	public static function bool( $value ): bool {
		if ( is_string( $value ) ) {
			return in_array( strtolower( $value ), array( '1', 'true', 'yes', 'on' ), true );
		}
		return (bool) $value;
	}

	/**
	 * Money amount or percentage.
	 *
	 * @param mixed $value Input.
	 * @return float
	 */
	public static function amount( $value ): float {
		$value = is_scalar( $value ) ? str_replace( ',', '.', (string) $value ) : '0';
		return is_numeric( $value ) ? round( max( -1000000.0, min( 1000000.0, (float) $value ) ), 4 ) : 0.0;
	}

	/**
	 * Lower or upper limit: a number (also a number of days for date fields)
	 * or an absolute date in the YYYY-MM-DD format.
	 *
	 * @param mixed $value Input.
	 * @return string
	 */
	public static function limit( $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return $value;
		}
		return self::number_or_empty( $value );
	}

	/**
	 * Number or an empty string.
	 *
	 * @param mixed $value Input.
	 * @return string
	 */
	public static function number_or_empty( $value ): string {
		$value = is_scalar( $value ) ? trim( str_replace( ',', '.', (string) $value ) ) : '';
		return is_numeric( $value ) ? (string) ( 0 + $value ) : '';
	}
}
