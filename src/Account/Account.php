<?php
/**
 * Account scoped fields.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Account;

use Beziworld\CheckoutFields\Checkout\Classic;
use Beziworld\CheckoutFields\Conditions\Evaluator;
use Beziworld\CheckoutFields\Fields\Labels;
use Beziworld\CheckoutFields\Fields\Values;
use Beziworld\CheckoutFields\Support\Input;
use Beziworld\CheckoutFields\Plugin;
use Beziworld\CheckoutFields\Validation\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Fields marked "Remember for the customer" are stored in user meta under
 * their field name, prefilled at the next checkout and editable in
 * My Account > Account details. Address fields (billing_ and shipping_) are
 * stored by WooCommerce with the customer address and are edited in the
 * address forms instead.
 */
class Account {

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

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
		add_action( 'woocommerce_edit_account_form', array( $this, 'account_form' ) );
		add_action( 'woocommerce_save_account_details_errors', array( $this, 'validate_account' ), 10, 2 );
		add_action( 'woocommerce_save_account_details', array( $this, 'save_account' ) );
	}

	/**
	 * Fields kept in user meta and editable in Account details.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function account_fields(): array {
		return array_filter(
			$this->plugin->config()->custom_fields(),
			static function ( $field ) {
				$address = in_array( $field['section'], array( 'billing', 'shipping' ), true ) && 0 === strpos( $field['key'], $field['section'] . '_' );
				return ! $address && ! empty( $field['display']['user_meta'] ) && ! empty( $field['display']['account'] ) && ! in_array( $field['type'], array( 'file', 'hidden' ), true ) && ! Evaluator::depends_on_cart( $field );
			}
		);
	}

	/**
	 * Stores remembered values for a customer.
	 *
	 * @param int                  $user_id User id.
	 * @param array<string, mixed> $data    Values by key.
	 */
	public function save_values( int $user_id, array $data ): void {
		foreach ( $this->plugin->config()->custom_fields() as $key => $field ) {
			if ( empty( $field['display']['user_meta'] ) || ! array_key_exists( $key, $data ) || in_array( $field['type'], array( 'file', 'hidden' ), true ) ) {
				continue;
			}
			update_user_meta( $user_id, $key, Values::normalize( $field, $data[ $key ] ) );
		}
	}

	/**
	 * Prints the fields in the Account details form.
	 */
	public function account_form(): void {
		if ( Classic::off() ) {
			return;
		}
		$fields = $this->account_fields();
		if ( empty( $fields ) ) {
			return;
		}
		$builder  = $this->plugin->builder();
		$priority = 0;
		echo '<fieldset class="bwcf-account-fields"><legend>' . esc_html__( 'Additional information', 'beziworld-checkout-fields-for-woocommerce' ) . '</legend>';
		foreach ( $fields as $key => $field ) {
			$priority += 10;
			$args      = $builder->custom( $field, $priority, (string) $field['section'] );
			$value     = get_user_meta( get_current_user_id(), $key, true );
			woocommerce_form_field( $key, $args, is_scalar( $value ) && '' !== (string) $value ? (string) $value : null );
		}
		wp_nonce_field( 'bwcf_account_fields', 'bwcf_account_nonce' );
		echo '</fieldset>';
	}

	/**
	 * Validates the Account details form.
	 *
	 * @param mixed $errors Errors.
	 * @param mixed $user   User data.
	 */
	public function validate_account( $errors, $user = null ): void {
		unset( $user );
		if ( ! $errors instanceof \WP_Error || Classic::off() || empty( $this->account_fields() ) ) {
			return;
		}
		if ( ! isset( $_POST['bwcf_account_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bwcf_account_nonce'] ) ), 'bwcf_account_fields' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; sanitised by Input::clean().
		$posted = Input::clean( wp_unslash( $_POST ) );
		foreach ( $this->account_fields() as $key => $field ) {
			$value = Values::normalize( $field, $posted[ $key ] ?? '' );
			if ( ! empty( $field['required'] ) && ! Evaluator::has_rules( $field ) && '' === $value ) {
				/* translators: %s: field label. */
				$errors->add( $key . '_required', esc_html( sprintf( __( '%s is a required field.', 'beziworld-checkout-fields-for-woocommerce' ), wp_strip_all_tags( Labels::label( $field ) ) ) ) );
				continue;
			}
			$error = Validator::validate( $field, $value, '' );
			if ( '' !== $error ) {
				$errors->add( $key . '_validation', esc_html( $error ) );
			}
		}
	}

	/**
	 * Saves the Account details form.
	 *
	 * @param mixed $user_id User id.
	 */
	public function save_account( $user_id ): void {
		if ( Classic::off() || ! isset( $_POST['bwcf_account_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bwcf_account_nonce'] ) ), 'bwcf_account_fields' ) ) {
			return;
		}
		if ( (int) $user_id !== get_current_user_id() && ! current_user_can( 'edit_user', (int) $user_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; sanitised by Input::clean().
		$posted = Input::clean( wp_unslash( $_POST ) );
		$data   = array();
		foreach ( array_keys( $this->account_fields() ) as $key ) {
			$data[ $key ] = $posted[ $key ] ?? '';
		}
		$this->save_values( (int) $user_id, $data );
	}
}
