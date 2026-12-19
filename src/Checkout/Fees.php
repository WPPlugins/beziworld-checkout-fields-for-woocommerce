<?php
/**
 * Fees added by field values.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Checkout;

use Beziworld\CheckoutFields\Conditions\Context;
use Beziworld\CheckoutFields\Conditions\Evaluator;
use Beziworld\CheckoutFields\Config\Repository;
use Beziworld\CheckoutFields\Config\Settings;
use Beziworld\CheckoutFields\Fields\Builder;
use Beziworld\CheckoutFields\Fields\Labels;
use Beziworld\CheckoutFields\Fields\Values;
use Beziworld\CheckoutFields\Support\Input;

defined( 'ABSPATH' ) || exit;

/**
 * Computes the fees of fields (a fixed amount or a percentage of the cart
 * subtotal when a field is filled or ticked, and prices of single options)
 * and adds them to the cart.
 *
 * The values come from the WooCommerce session: the classic checkout stores
 * them on every order review update, the checkout block through a Store API
 * cart update. When the order is placed, the fees are computed again from
 * the submitted values, so a manipulated session cannot avoid a fee.
 */
class Fees {

	public const SESSION = 'bwcf_values';

	/**
	 * Configuration.
	 *
	 * @var Repository
	 */
	private $repo;

	/**
	 * Conditions.
	 *
	 * @var Evaluator
	 */
	private $evaluator;

	/**
	 * Creates the module.
	 *
	 * @param Repository $repo      Configuration.
	 * @param Evaluator  $evaluator Conditions.
	 */
	public function __construct( Repository $repo, Evaluator $evaluator ) {
		$this->repo      = $repo;
		$this->evaluator = $evaluator;
	}

	/**
	 * Hooks into WooCommerce.
	 */
	public function register(): void {
		add_action( 'woocommerce_cart_calculate_fees', array( $this, 'add_fees' ), 20 );
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'from_review' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'from_checkout' ), 5 );
		add_action( 'woocommerce_cart_emptied', array( $this, 'forget' ) );
	}

	/**
	 * Fields with fees.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fee_fields(): array {
		return array_filter(
			$this->repo->custom_fields(),
			static function ( $field ) {
				return Builder::has_fee( $field );
			}
		);
	}

	/**
	 * Keys whose values matter for fees: fee fields and the fields their conditions read.
	 *
	 * @return string[]
	 */
	public function relevant_keys(): array {
		$keys = array();
		foreach ( $this->fee_fields() as $key => $field ) {
			$keys[] = $key;
			foreach ( $field['conditions']['rules'] as $rule ) {
				if ( 'field' === $rule['type'] ) {
					$keys[] = $rule['field'];
				}
			}
		}
		return array_values( array_unique( array_merge( $keys, array( 'billing_country', 'shipping_country' ) ) ) );
	}

	/**
	 * Stores the values relevant for fees in the session.
	 *
	 * @param array<string, mixed> $values Raw submitted values.
	 */
	public function remember( array $values ): void {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$keep = array();
		foreach ( $this->relevant_keys() as $key ) {
			if ( ! array_key_exists( $key, $values ) ) {
				continue;
			}
			$field        = $this->repo->field( $key );
			$keep[ $key ] = null === $field ? sanitize_text_field( is_scalar( $values[ $key ] ) ? (string) $values[ $key ] : '' ) : Values::normalize( $field, $values[ $key ] );
		}
		WC()->session->set( self::SESSION, $keep );
	}

	/**
	 * Classic checkout: values from the order review request.
	 *
	 * @param mixed $post_data Serialised form.
	 */
	public function from_review( $post_data ): void {
		if ( ! is_string( $post_data ) || empty( $this->fee_fields() ) ) {
			return;
		}
		if ( ! Input::verified( Input::REVIEW ) ) {
			return;
		}
		$this->remember( Input::parse( wp_unslash( $post_data ) ) );
	}

	/**
	 * Classic checkout: values of the submitted order, before totals are computed.
	 */
	public function from_checkout(): void {
		if ( empty( $this->fee_fields() ) ) {
			return;
		}
		if ( ! Input::verified( Input::CHECKOUT ) ) {
			return;
		}
		$this->remember( Input::post( Input::CHECKOUT ) );
		WC()->cart->calculate_totals();
	}

	/**
	 * Clears the stored values.
	 */
	public function forget(): void {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION, null );
		}
	}

	/**
	 * Values stored in the session.
	 *
	 * @return array<string, string>
	 */
	public function session_values(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return array();
		}
		$values = WC()->session->get( self::SESSION, array() );
		return is_array( $values ) ? $values : array();
	}

	/**
	 * Fees for a set of values.
	 *
	 * @param array<string, string> $values   Normalised values.
	 * @param float                 $subtotal Cart subtotal the percentages refer to.
	 * @param Context|null          $ctx      Context, the current cart when null.
	 * @return array<int, array{id: string, name: string, amount: float, taxable: bool}>
	 */
	public function compute( array $values, float $subtotal, ?Context $ctx = null ): array {
		$ctx  = $ctx ?? Context::current( $values );
		$fees = array();
		foreach ( $this->fee_fields() as $key => $field ) {
			$value = (string) ( $values[ $key ] ?? '' );
			if ( '' === $value || ! $this->evaluator->state( $field, $ctx )['visible'] ) {
				continue;
			}
			$amount = 0.0;
			$base   = 'percent' === $field['fee']['mode'] ? $subtotal / 100 : 1.0;
			if ( ! empty( $field['fee']['enabled'] ) ) {
				$amount += (float) $field['fee']['amount'] * $base;
			}
			if ( ! empty( $field['options'] ) ) {
				$chosen = Values::split( $value, (string) $field['type'] );
				foreach ( $field['options'] as $option ) {
					if ( in_array( (string) $option['value'], $chosen, true ) ) {
						$amount += (float) $option['price'] * $base;
					}
				}
			}
			$amount = round( $amount, wc_get_price_decimals() );
			if ( 0.0 === $amount ) {
				continue;
			}
			$name = Labels::text( (string) $field['fee']['label'], $key . '.fee' );
			$fee  = array(
				'id'      => 'bwcf-' . $key,
				'name'    => '' !== $name ? $name : wp_strip_all_tags( Labels::label( $field ) ),
				'amount'  => $amount,
				'taxable' => ! empty( $field['fee']['taxable'] ),
			);

			/**
			 * Filters a fee before it is added to the cart; return null to skip it.
			 *
			 * @param array|null           $fee   Fee: id, name, amount, taxable.
			 * @param array<string, mixed> $field Field.
			 * @param string               $value Value.
			 */
			$fee = apply_filters( 'bwcf/fee', $fee, $field, $value );
			if ( is_array( $fee ) ) {
				$fees[] = $fee;
			}
		}
		return $fees;
	}

	/**
	 * Adds the fees to the cart.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public function add_fees( $cart ): void {
		if ( ! $cart instanceof \WC_Cart || ( is_admin() && ! wp_doing_ajax() ) || empty( $this->fee_fields() ) ) {
			return;
		}
		try {
			foreach ( $this->compute( $this->session_values(), (float) $cart->get_subtotal() ) as $fee ) {
				$cart->fees_api()->add_fee(
					array(
						'id'        => $fee['id'],
						'name'      => $fee['name'],
						'amount'    => $fee['amount'],
						'taxable'   => $fee['taxable'],
						'tax_class' => (string) Settings::get( 'fee_tax_class' ),
					)
				);
			}
		} catch ( \Throwable $e ) {
			\Beziworld\CheckoutFields\Support\Log::error( 'Fee calculation failed: ' . $e->getMessage() );
		}
	}

	/**
	 * Makes the fee lines of an order match the submitted values (checkout block).
	 *
	 * @param \WC_Order             $order  Order.
	 * @param array<string, string> $values Normalised values.
	 * @return bool Whether the order was changed.
	 */
	public function sync_order( \WC_Order $order, array $values ): bool {
		if ( empty( $this->fee_fields() ) ) {
			return false;
		}
		$subtotal = 0.0;
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof \WC_Order_Item_Product ) {
				$subtotal += (float) $item->get_subtotal();
			}
		}
		$wanted  = array();
		foreach ( $this->compute( $values, $subtotal, Context::from_order( $order, $values ) ) as $fee ) {
			$wanted[ $fee['name'] ] = $fee;
		}
		$names   = array();
		foreach ( $this->fee_fields() as $key => $field ) {
			$name    = Labels::text( (string) $field['fee']['label'], $key . '.fee' );
			$names[] = '' !== $name ? $name : wp_strip_all_tags( Labels::label( $field ) );
		}
		$current = array();
		foreach ( $order->get_fees() as $item_id => $item ) {
			if ( in_array( $item->get_name(), $names, true ) ) {
				$current[ $item->get_name() ] = array( $item_id, (float) $item->get_total() );
			}
		}
		$same = count( $current ) === count( $wanted );
		foreach ( $wanted as $name => $fee ) {
			if ( ! isset( $current[ $name ] ) || abs( $current[ $name ][1] - $fee['amount'] ) > 0.009 ) {
				$same = false;
			}
		}
		if ( $same ) {
			return false;
		}
		foreach ( $current as $entry ) {
			$order->remove_item( $entry[0] );
		}
		foreach ( $wanted as $fee ) {
			$item = new \WC_Order_Item_Fee();
			$item->set_name( $fee['name'] );
			$item->set_amount( (string) $fee['amount'] );
			$item->set_total( (string) $fee['amount'] );
			$item->set_tax_status( $fee['taxable'] ? 'taxable' : 'none' );
			$item->set_tax_class( (string) Settings::get( 'fee_tax_class' ) );
			$order->add_item( $item );
		}
		$order->calculate_totals( true );
		return true;
	}
}
