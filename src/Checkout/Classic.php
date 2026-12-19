<?php
/**
 * Classic (shortcode) checkout and the classic address forms.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Checkout;

use Beziworld\CheckoutFields\Conditions\Context;
use Beziworld\CheckoutFields\Conditions\Evaluator;
use Beziworld\CheckoutFields\Config\Schema;
use Beziworld\CheckoutFields\Config\Settings;
use Beziworld\CheckoutFields\Fields\Labels;
use Beziworld\CheckoutFields\Fields\Types;
use Beziworld\CheckoutFields\Fields\Values;
use Beziworld\CheckoutFields\Files\Uploads;
use Beziworld\CheckoutFields\Plugin;
use Beziworld\CheckoutFields\Support\Input;
use Beziworld\CheckoutFields\Support\Log;
use Beziworld\CheckoutFields\Support\Templates;
use Beziworld\CheckoutFields\Validation\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Applies the configuration to the classic checkout: billing, shipping and
 * order fields, custom sections at checkout hooks, custom field types,
 * live conditional logic, validation and saving.
 *
 * Every filter runs inside a guard: if anything throws, the fields arrive at
 * WooCommerce unchanged and the error is logged, so the checkout keeps working.
 */
class Classic {

	/**
	 * Group prefix of custom sections in the checkout fields array.
	 */
	public const GROUP = 'bwcf_';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * When true, the filters leave the fields untouched (used to read the WooCommerce defaults).
	 *
	 * @var bool
	 */
	public static $bypass = false;

	/**
	 * Creates the module.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hooks into WooCommerce.
	 */
	public function register(): void {
		add_filter( 'woocommerce_billing_fields', array( $this, 'billing_fields' ), 1000 );
		add_filter( 'woocommerce_shipping_fields', array( $this, 'shipping_fields' ), 1000 );
		add_filter( 'woocommerce_checkout_fields', array( $this, 'checkout_fields' ), 1000 );
		foreach ( array( 'bwcf_multiselect', 'bwcf_multicheckbox', 'bwcf_color', 'bwcf_file', 'bwcf_heading', 'bwcf_paragraph' ) as $type ) {
			add_filter( 'woocommerce_form_field_' . $type, array( $this, 'render_field' ), 10, 4 );
		}
		add_filter( 'woocommerce_form_field_args', array( $this, 'form_field_args' ), 10, 3 );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'posted_data' ), 20 );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save' ), 20, 2 );
		add_action( 'woocommerce_checkout_update_user_meta', array( $this, 'save_user' ), 10, 2 );
		add_filter( 'woocommerce_checkout_get_value', array( $this, 'get_value' ), 20, 2 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'fragments' ) );
		add_action( 'woocommerce_checkout_before_customer_details', array( $this, 'state_holder' ), 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 20 );
		add_action( 'woocommerce_after_save_address_validation', array( $this, 'validate_address' ), 10, 4 );
		add_action( 'woocommerce_customer_save_address', array( $this, 'normalize_address' ), 10, 2 );
		add_action( 'init', array( $this, 'hook_sections' ), 20 );
	}

	/**
	 * Whether front-end changes are switched off.
	 *
	 * @return bool
	 */
	public static function off(): bool {
		return self::$bypass || (bool) Settings::get( 'safe_mode' ) || ( defined( 'BWCF_SAFE_MODE' ) && BWCF_SAFE_MODE );
	}

	/**
	 * Runs a callback and returns the fallback when it fails.
	 *
	 * @param callable $callback Callback.
	 * @param mixed    $fallback Value returned on failure.
	 * @return mixed
	 */
	public static function guard( callable $callback, $fallback ) {
		try {
			return $callback();
		} catch ( \Throwable $e ) {
			Log::error( 'Checkout fields fallback: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() );
			return $fallback;
		}
	}

	/**
	 * Context of the current address form.
	 *
	 * @return string checkout or account.
	 */
	private static function form_context(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only reads which form is being saved; WooCommerce verifies the nonce.
		$saving = isset( $_POST['action'] ) && 'edit_address' === sanitize_key( wp_unslash( $_POST['action'] ) );
		return $saving || ( function_exists( 'is_account_page' ) && is_account_page() && ! is_checkout() ) ? 'account' : 'checkout';
	}

	/**
	 * Billing fields of the checkout and of My Account.
	 *
	 * @param mixed $fields Fields.
	 * @return mixed
	 */
	public function billing_fields( $fields ) {
		return $this->address_fields( 'billing', $fields );
	}

	/**
	 * Shipping fields of the checkout and of My Account.
	 *
	 * @param mixed $fields Fields.
	 * @return mixed
	 */
	public function shipping_fields( $fields ) {
		return $this->address_fields( 'shipping', $fields );
	}

	/**
	 * Applies an address section.
	 *
	 * @param string $section Section.
	 * @param mixed  $fields  Fields.
	 * @return mixed
	 */
	private function address_fields( string $section, $fields ) {
		if ( ! is_array( $fields ) || self::off() ) {
			return $fields;
		}
		return self::guard(
			function () use ( $section, $fields ) {
				$context = self::form_context();
				// With the checkout block, WooCommerce shows the block fields in My Account itself.
				$customs = ! ( 'account' === $context && $this->plugin->blocks()->active() );
				return $this->plugin->builder()->apply( $section, $fields, $context, $customs );
			},
			$fields
		);
	}

	/**
	 * Order fields, custom sections and request-specific conditions.
	 *
	 * @param mixed $fields Checkout fields by group.
	 * @return mixed
	 */
	public function checkout_fields( $fields ) {
		if ( ! is_array( $fields ) || self::off() ) {
			return $fields;
		}
		return self::guard(
			function () use ( $fields ) {
				$builder         = $this->plugin->builder();
				$fields['order'] = $builder->apply( 'order', isset( $fields['order'] ) && is_array( $fields['order'] ) ? $fields['order'] : array() );
				foreach ( $this->plugin->config()->custom_sections() as $id => $section ) {
					$fields[ self::GROUP . $id ] = $builder->apply( (string) $id, array() );
				}
				if ( Input::verified( Input::CHECKOUT ) ) {
					$fields = $this->apply_conditions( $fields, Context::current( Input::post( Input::CHECKOUT ) ) );
				}
				$this->plugin->detector()->remember( $fields );
				return $fields;
			},
			$fields
		);
	}

	/**
	 * Removes hidden conditional fields and sets the required flag of the visible ones.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $fields Checkout fields.
	 * @param Context                                            $ctx    Context.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public function apply_conditions( array $fields, Context $ctx ): array {
		foreach ( $fields as $group => $group_fields ) {
			if ( ! is_array( $group_fields ) ) {
				continue;
			}
			foreach ( $group_fields as $key => $args ) {
				if ( empty( $args['bwcf'] ) ) {
					continue;
				}
				$config = $this->plugin->config()->field( (string) $args['bwcf'] );
				if ( null === $config || ! Evaluator::has_rules( $config ) ) {
					continue;
				}
				$state = $this->plugin->evaluator()->state( $config, $ctx );
				if ( ! $state['visible'] ) {
					unset( $fields[ $group ][ $key ] );
					continue;
				}
				$fields[ $group ][ $key ]['required'] = $state['required'];
			}
		}
		return $fields;
	}

	/**
	 * Hooks the custom sections into their checkout positions.
	 */
	public function hook_sections(): void {
		if ( self::off() ) {
			return;
		}
		$positions = array();
		foreach ( $this->plugin->config()->custom_sections() as $id => $section ) {
			$positions[ (string) $section['position'] ][] = (string) $id;
		}
		foreach ( $positions as $hook => $ids ) {
			add_action(
				$hook,
				function () use ( $ids, $hook ) {
					foreach ( $ids as $id ) {
						$this->render_section( $id, in_array( $hook, Schema::review_positions(), true ) );
					}
				},
				20
			);
		}
	}

	/**
	 * Prints a custom section.
	 *
	 * @param string $id     Section id.
	 * @param bool   $review Whether the position is inside the refreshed order review.
	 */
	public function render_section( string $id, bool $review = false ): void {
		$section = $this->plugin->config()->section( $id );
		if ( null === $section || ! function_exists( 'WC' ) || ! WC()->checkout() ) {
			return;
		}
		$fields = WC()->checkout()->get_checkout_fields( self::GROUP . $id );
		if ( empty( $fields ) ) {
			return;
		}
		$posted = $review ? Input::review_form() : array();
		Templates::render(
			'checkout/section.php',
			array(
				'section' => $section,
				'title'   => Labels::text( (string) $section['label'], 'section.' . $id ),
				'fields'  => $fields,
				'values'  => $posted,
			)
		);
	}

	/**
	 * Adds the ids the scripts rely on to every configured field.
	 *
	 * @param mixed  $args  Arguments.
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	public function form_field_args( $args, $key, $value ) {
		unset( $value );
		if ( is_array( $args ) && ! empty( $args['bwcf'] ) ) {
			$args['custom_attributes']                  = isset( $args['custom_attributes'] ) ? (array) $args['custom_attributes'] : array();
			$args['custom_attributes']['data-bwcf-key'] = (string) $key;
		}
		return $args;
	}

	/**
	 * Renders the field types WooCommerce does not know.
	 *
	 * @param string $html  Markup from WooCommerce (empty for unknown types).
	 * @param string $key   Field key.
	 * @param mixed  $args  Arguments.
	 * @param mixed  $value Value.
	 * @return string
	 */
	public function render_field( $html, $key, $args, $value ) {
		if ( ! is_array( $args ) || empty( $args['bwcf_field'] ) ) {
			return $html;
		}
		return (string) self::guard(
			function () use ( $key, $args, $value ) {
				return self::markup( (string) $key, $args, $value );
			},
			$html
		);
	}

	/**
	 * Markup of a custom field type.
	 *
	 * @param string               $key   Key.
	 * @param array<string, mixed> $args  Arguments.
	 * @param mixed                $value Value.
	 * @return string
	 */
	public static function markup( string $key, array $args, $value ): string {
		$field    = (array) $args['bwcf_field'];
		$type     = (string) $field['type'];
		$id       = (string) ( $args['id'] ?? $key );
		$classes  = array_merge( array( 'form-row' ), (array) $args['class'] );
		$required = ! empty( $args['required'] );
		if ( $required ) {
			$classes[] = 'validate-required';
		}
		$value     = null === $value || '' === $value ? (string) ( $args['default'] ?? '' ) : $value;
		$indicator = $required ? '&nbsp;<span class="required" aria-hidden="true">*</span>' : '&nbsp;<span class="optional">(' . esc_html__( 'optional', 'beziworld-checkout-fields-for-woocommerce' ) . ')</span>';
		$label     = (string) $args['label'];
		$desc      = '' !== (string) $args['description'] ? '<span class="description" id="' . esc_attr( $id ) . '-description">' . wp_kses_post( (string) $args['description'] ) . '</span>' : '';
		$open      = '<div class="' . esc_attr( implode( ' ', array_unique( $classes ) ) ) . '" id="' . esc_attr( $id ) . '_field" data-priority="' . esc_attr( (string) ( $args['priority'] ?? '' ) ) . '" data-bwcf-key="' . esc_attr( $key ) . '">';

		switch ( $type ) {
			case 'heading':
				return $open . '<h3 class="bwcf-heading">' . wp_kses_post( $label ) . '</h3>' . $desc . '</div>';
			case 'paragraph':
				return $open . '<div class="bwcf-paragraph">' . wp_kses_post( Labels::text( (string) $field['content'], $field['key'] . '.content' ) ) . '</div></div>';
		}

		$items   = is_array( $value ) ? array_map( 'strval', $value ) : Values::split( (string) $value, $type );
		$control = '';
		switch ( $type ) {
			case 'multiselect':
				$control = '<select multiple name="' . esc_attr( $key ) . '[]" id="' . esc_attr( $id ) . '" class="select bwcf-multiselect" data-bwcf-key="' . esc_attr( $key ) . '"' . ( $required ? ' aria-required="true"' : '' ) . '>';
				foreach ( (array) $args['options'] as $option_value => $option_label ) {
					$control .= '<option value="' . esc_attr( (string) $option_value ) . '"' . ( in_array( (string) $option_value, $items, true ) ? ' selected' : '' ) . '>' . esc_html( (string) $option_label ) . '</option>';
				}
				$control .= '</select>';
				break;
			case 'multicheckbox':
				$control = '<span class="bwcf-choices" role="group" aria-labelledby="' . esc_attr( $id ) . '-label">';
				foreach ( (array) $args['options'] as $option_value => $option_label ) {
					$option_id = $id . '_' . sanitize_html_class( (string) $option_value );
					$control  .= '<label class="checkbox bwcf-choice" for="' . esc_attr( $option_id ) . '"><input type="checkbox" class="input-checkbox" name="' . esc_attr( $key ) . '[]" id="' . esc_attr( $option_id ) . '" value="' . esc_attr( (string) $option_value ) . '" data-bwcf-key="' . esc_attr( $key ) . '"' . ( in_array( (string) $option_value, $items, true ) ? ' checked' : '' ) . '> ' . esc_html( (string) $option_label ) . '</label>';
				}
				$control .= '</span>';
				break;
			case 'color':
				$current  = is_string( $value ) && preg_match( '/^#[0-9a-fA-F]{6}$/', $value ) ? strtolower( $value ) : '';
				$control  = '<span class="bwcf-color-wrap"><input type="color" class="bwcf-color-picker" value="' . esc_attr( '' === $current ? '#000000' : $current ) . '" aria-hidden="true" tabindex="-1">';
				$control .= '<input type="text" class="input-text bwcf-color" name="' . esc_attr( $key ) . '" id="' . esc_attr( $id ) . '" value="' . esc_attr( $current ) . '" placeholder="#rrggbb" maxlength="7" pattern="#[0-9a-fA-F]{6}" data-bwcf-key="' . esc_attr( $key ) . '"' . ( $required ? ' aria-required="true"' : '' ) . '></span>';
				break;
			case 'file':
				$accept   = array();
				foreach ( (array) $field['file']['types'] as $ext ) {
					$accept[] = '.' . $ext;
					if ( 'jpg' === $ext ) {
						$accept[] = '.jpeg';
					}
				}
				$control  = '<input type="file" class="input-text bwcf-file-input" id="' . esc_attr( $id ) . '" data-bwcf-file="' . esc_attr( $key ) . '" accept="' . esc_attr( implode( ',', $accept ) ) . '"' . ( $required ? ' aria-required="true"' : '' ) . '>';
				$control .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( is_string( $value ) && preg_match( '/^[a-z0-9]{32}$/', $value ) ? $value : '' ) . '" data-bwcf-key="' . esc_attr( $key ) . '" class="bwcf-file-token">';
				$control .= '<span class="bwcf-file-status" aria-live="polite"></span>';
				$control .= '<span class="bwcf-file-hint">' . esc_html(
					sprintf(
						/* translators: 1: list of file types, 2: maximum size. */
						__( 'Allowed: %1$s, up to %2$s.', 'beziworld-checkout-fields-for-woocommerce' ),
						strtoupper( implode( ', ', (array) $field['file']['types'] ) ),
						size_format( (int) ( (float) $field['file']['max_mb'] * MB_IN_BYTES ) )
					)
				) . '</span>';
				break;
			default:
				return '';
		}
		$label_html = '' !== $label ? '<label for="' . esc_attr( $id ) . '" id="' . esc_attr( $id ) . '-label">' . wp_kses_post( $label ) . $indicator . '</label>' : '';
		return $open . $label_html . '<span class="woocommerce-input-wrapper">' . $control . $desc . '</span></div>';
	}

	/**
	 * Normalises the submitted values of configured fields.
	 *
	 * @param mixed $data Posted data.
	 * @return mixed
	 */
	public function posted_data( $data ) {
		if ( ! is_array( $data ) || self::off() ) {
			return $data;
		}
		return self::guard(
			function () use ( $data ) {
				foreach ( $this->plugin->config()->custom_fields( false ) as $key => $field ) {
					if ( ! array_key_exists( $key, $data ) ) {
						continue;
					}
					if ( ! Types::stores( (string) $field['type'] ) ) {
						unset( $data[ $key ] );
						continue;
					}
					$data[ $key ] = 'hidden' === $field['type'] ? Labels::text( (string) $field['default'], $key . '.default' ) : Values::normalize( $field, $data[ $key ] );
				}
				return $data;
			},
			$data
		);
	}

	/**
	 * Validates the submitted order.
	 *
	 * @param mixed     $data   Posted data.
	 * @param \WP_Error $errors Errors.
	 */
	public function validate( $data, $errors ): void {
		if ( ! is_array( $data ) || ! $errors instanceof \WP_Error || self::off() ) {
			return;
		}
		self::guard(
			function () use ( $data, $errors ) {
				$ship = ! empty( $data['ship_to_different_address'] );
				foreach ( WC()->checkout()->get_checkout_fields() as $group => $fields ) {
					if ( 'shipping' === $group && ! $ship ) {
						continue;
					}
					foreach ( (array) $fields as $key => $args ) {
						if ( empty( $args['bwcf'] ) || ! array_key_exists( $key, $data ) ) {
							continue;
						}
						$field = $this->plugin->config()->field( (string) $args['bwcf'] );
						if ( null === $field ) {
							continue;
						}
						$value = is_scalar( $data[ $key ] ) ? (string) $data[ $key ] : '';
						if ( 'file' === $field['type'] ) {
							if ( '' !== $value ) {
								$claim = $this->plugin->uploads()->claim( $value, $key );
								if ( is_wp_error( $claim ) ) {
									$errors->add( $key . '_validation', $claim->get_error_message(), array( 'id' => $key ) );
								}
							}
							continue;
						}
						$country = 'shipping' === $group ? (string) ( $data['shipping_country'] ?? '' ) : (string) ( $data['billing_country'] ?? '' );
						$error   = Validator::validate( $field, $value, $country );
						if ( '' !== $error ) {
							$errors->add( $key . '_validation', esc_html( $error ), array( 'id' => $key ) );
						}
					}
				}
			},
			null
		);
	}

	/**
	 * Saves the values of fields added in the editor to the order.
	 *
	 * @param \WC_Order $order Order.
	 * @param mixed     $data  Posted data.
	 */
	public function save( $order, $data ): void {
		if ( ! $order instanceof \WC_Order || ! is_array( $data ) || self::off() ) {
			return;
		}
		self::guard(
			function () use ( $order, $data ) {
				$this->store( $order, $data );
				if ( $order->get_customer_id() > 0 ) {
					$this->plugin->account()->save_values( (int) $order->get_customer_id(), $data );
				}
			},
			null
		);
	}

	/**
	 * Stores values on an order.
	 *
	 * @param \WC_Order             $order  Order.
	 * @param array<string, mixed>  $data   Normalised values by key.
	 */
	public function store( \WC_Order $order, array $data ): void {
		foreach ( $this->plugin->config()->custom_fields() as $key => $field ) {
			if ( 'hidden' === $field['type'] ) {
				$value = Labels::text( (string) $field['default'], $key . '.default' );
				if ( '' !== $value ) {
					$order->update_meta_data( '_' . $key, $value );
				}
				continue;
			}
			if ( ! array_key_exists( $key, $data ) ) {
				continue;
			}
			$value = is_scalar( $data[ $key ] ) ? (string) $data[ $key ] : '';
			if ( 'file' === $field['type'] ) {
				if ( '' !== $value ) {
					$claim = $this->plugin->uploads()->claim( $value, $key );
					if ( ! is_wp_error( $claim ) ) {
						$this->plugin->uploads()->attach( $order, $field, $claim );
					}
				}
				continue;
			}
			if ( '' === $value ) {
				$order->delete_meta_data( '_' . $key );
				continue;
			}
			$order->update_meta_data( '_' . $key, $value );
		}

		/**
		 * Fires after the field values are stored on an order (classic and block checkout).
		 *
		 * @param \WC_Order            $order Order.
		 * @param array<string, mixed> $data  Values.
		 */
		do_action( 'bwcf/order_fields_saved', $order, $data );
	}

	/**
	 * Saves fields marked as account fields to the customer.
	 *
	 * @param int   $user_id User id.
	 * @param mixed $data    Posted data.
	 */
	public function save_user( $user_id, $data ): void {
		if ( ! is_array( $data ) || (int) $user_id <= 0 || self::off() ) {
			return;
		}
		$this->plugin->account()->save_values( (int) $user_id, $data );
	}

	/**
	 * Prefills account fields from the customer.
	 *
	 * @param mixed  $value Value.
	 * @param string $input Key.
	 * @return mixed
	 */
	public function get_value( $value, $input ) {
		if ( null !== $value || ! is_user_logged_in() || self::off() ) {
			return $value;
		}
		$field = $this->plugin->config()->field( (string) $input );
		if ( null === $field || 'custom' !== $field['origin'] || empty( $field['display']['user_meta'] ) ) {
			return $value;
		}
		$stored = get_user_meta( get_current_user_id(), (string) $input, true );
		return '' === $stored || ! is_scalar( $stored ) ? $value : (string) $stored;
	}

	/**
	 * Element that receives the server-side condition results.
	 */
	public function state_holder(): void {
		if ( self::off() ) {
			return;
		}
		echo '<div id="bwcf-state" hidden data-state="' . esc_attr( (string) wp_json_encode( $this->server_state( Context::current() ) ) ) . '"></div>';
	}

	/**
	 * Refreshes the condition results with every order review update.
	 *
	 * @param mixed $fragments Fragments.
	 * @return mixed
	 */
	public function fragments( $fragments ) {
		if ( ! is_array( $fragments ) || self::off() ) {
			return $fragments;
		}
		return self::guard(
			function () use ( $fragments ) {
				$values                   = Input::review_form();
				$fragments['#bwcf-state'] = '<div id="bwcf-state" hidden data-state="' . esc_attr( (string) wp_json_encode( $this->server_state( Context::current( $values ) ) ) ) . '"></div>';
				return $fragments;
			},
			$fragments
		);
	}

	/**
	 * Results of the rules the browser cannot evaluate (cart, products, roles).
	 *
	 * @param Context $ctx Context.
	 * @return array<string, array<int, bool|null>> Field key => result per rule, null where the browser decides.
	 */
	public function server_state( Context $ctx ): array {
		$out = array();
		foreach ( $this->plugin->config()->get()['sections'] as $section ) {
			foreach ( $section['fields'] as $field ) {
				if ( ! Evaluator::has_rules( $field ) ) {
					continue;
				}
				$results = array();
				foreach ( $field['conditions']['rules'] as $rule ) {
					$results[] = in_array( $rule['type'], array( 'field', 'country', 'shipping_method', 'payment_method' ), true ) ? null : $this->plugin->evaluator()->rule( $rule, $ctx );
				}
				$out[ $field['key'] ] = $results;
			}
		}
		return $out;
	}

	/**
	 * Field data for the checkout script.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function script_fields(): array {
		$out = array();
		foreach ( $this->plugin->config()->get()['sections'] as $sid => $section ) {
			foreach ( $section['fields'] as $field ) {
				if ( empty( $field['enabled'] ) ) {
					continue;
				}
				$has_rules = Evaluator::has_rules( $field );
				$v         = $field['validation'];
				if ( ! $has_rules && '' === $v['rule'] && 0 === (int) $v['min_length'] && 0 === (int) $v['max_length'] && 'custom' !== $field['origin'] ) {
					continue;
				}
				$out[ $field['key'] ] = array(
					'section'  => (string) $sid,
					'type'     => (string) $field['type'],
					'label'    => wp_strip_all_tags( Labels::label( $field ) ),
					'required' => ! empty( $field['required'] ),
					'action'   => (string) $field['conditions']['action'],
					'match'    => (string) $field['conditions']['match'],
					'rules'    => $has_rules ? $field['conditions']['rules'] : array(),
					'rule'     => (string) $v['rule'],
					'pattern'  => 'regex' === $v['rule'] ? (string) $v['pattern'] : '',
					'minLen'   => (int) $v['min_length'],
					'maxLen'   => (int) $v['max_length'],
					'message'  => '' !== (string) $v['message'] ? Labels::text( (string) $v['message'], $field['key'] . '.message' ) : '',
				);
			}
		}

		/**
		 * Filters the field data passed to the checkout scripts.
		 *
		 * @param array<string, array<string, mixed>> $out Field key => data.
		 */
		return (array) apply_filters( 'bwcf/script_fields', $out );
	}

	/**
	 * Loads the checkout script on the classic checkout and the address forms.
	 */
	public function assets(): void {
		if ( self::off() || ! function_exists( 'is_checkout' ) ) {
			return;
		}
		$checkout = ( is_checkout() || ( wc_get_page_id( 'checkout' ) > 0 && is_page( wc_get_page_id( 'checkout' ) ) ) ) && ! is_order_received_page();
		$account  = function_exists( 'is_account_page' ) && is_account_page();
		if ( ! $checkout && ! $account ) {
			return;
		}
		wp_enqueue_style( 'bwcf-checkout', BWCF_URL . 'assets/front/checkout.css', array(), BWCF_VERSION );
		wp_enqueue_script( 'bwcf-checkout', BWCF_URL . 'assets/front/checkout.js', array( 'jquery', 'wp-i18n' ), BWCF_VERSION, array( 'in_footer' => true ) );
		wp_set_script_translations( 'bwcf-checkout', 'beziworld-checkout-fields-for-woocommerce', BWCF_DIR . 'languages' );
		$data = array(
			'fields'  => $this->script_fields(),
			'live'    => (bool) Settings::get( 'live_validation' ),
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( Uploads::NONCE ),
			'vat'     => \Beziworld\CheckoutFields\Validation\Identifiers::vat_patterns(),
			'context' => $checkout ? 'checkout' : 'account',
		);
		wp_add_inline_script( 'bwcf-checkout', 'window.bwcfCheckout = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Validates custom fields of the address forms in My Account.
	 *
	 * @param int          $user_id      User id.
	 * @param string       $address_type billing or shipping.
	 * @param array|mixed  $address      Address fields.
	 * @param \WC_Customer $customer     Customer.
	 */
	public function validate_address( $user_id, $address_type, $address = array(), $customer = null ): void {
		unset( $user_id, $customer );
		if ( self::off() || ! is_array( $address ) || ! Input::verified( Input::ADDRESS ) ) {
			return;
		}
		foreach ( $address as $key => $args ) {
			if ( ! is_array( $args ) || empty( $args['bwcf'] ) ) {
				continue;
			}
			$field = $this->plugin->config()->field( (string) $args['bwcf'] );
			if ( null === $field ) {
				continue;
			}
			$raw     = Input::value( (string) $key, Input::ADDRESS );
			$value   = 'custom' === $field['origin'] ? Values::normalize( $field, $raw ) : sanitize_text_field( is_scalar( $raw ) ? (string) $raw : '' );
			$country = Input::value( $address_type . '_country', Input::ADDRESS );
			$country = is_string( $country ) ? $country : '';
			$error   = Validator::validate( $field, $value, $country );
			if ( '' !== $error ) {
				wc_add_notice( esc_html( $error ), 'error', array( 'id' => $key ) );
			}
		}
	}

	/**
	 * Stores multi-value fields of the address forms in the plugin format.
	 *
	 * @param int    $user_id      User id.
	 * @param string $address_type billing or shipping.
	 */
	public function normalize_address( $user_id, $address_type ): void {
		if ( self::off() || ! Input::verified( Input::ADDRESS ) ) {
			return;
		}
		$section = $this->plugin->config()->section( (string) $address_type );
		if ( null === $section ) {
			return;
		}
		foreach ( $section['fields'] as $field ) {
			if ( 'custom' !== $field['origin'] || ! Types::is_multi( (string) $field['type'] ) ) {
				continue;
			}
			$raw = Input::value( (string) $field['key'], Input::ADDRESS );
			update_user_meta( (int) $user_id, (string) $field['key'], Values::normalize( $field, $raw ) );
		}
	}
}
