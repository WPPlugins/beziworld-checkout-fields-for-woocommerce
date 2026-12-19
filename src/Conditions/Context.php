<?php
/**
 * Data that conditions are evaluated against.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Conditions;

defined( 'ABSPATH' ) || exit;

/**
 * A snapshot of the cart, the customer and the submitted field values.
 */
class Context {

	/**
	 * Field values, key => normalised value.
	 *
	 * @var array<string, string>
	 */
	public $values = array();

	/**
	 * Product and variation ids in the cart.
	 *
	 * @var int[]
	 */
	public $products = array();

	/**
	 * Category ids (with ancestors) of the products in the cart.
	 *
	 * @var int[]
	 */
	public $categories = array();

	/**
	 * Cart total including tax and shipping.
	 *
	 * @var float
	 */
	public $total = 0.0;

	/**
	 * Chosen shipping rate ids (method:instance).
	 *
	 * @var string[]
	 */
	public $shipping = array();

	/**
	 * Chosen payment method id.
	 *
	 * @var string
	 */
	public $payment = '';

	/**
	 * Billing country.
	 *
	 * @var string
	 */
	public $billing_country = '';

	/**
	 * Shipping country.
	 *
	 * @var string
	 */
	public $shipping_country = '';

	/**
	 * Roles of the current user; guest for visitors.
	 *
	 * @var string[]
	 */
	public $roles = array();

	/**
	 * Whether cart data is available (false in My Account and on the order screen).
	 *
	 * @var bool
	 */
	public $has_cart = false;

	/**
	 * Context from the current cart and session.
	 *
	 * @param array<string, mixed> $values Submitted values, key => raw value.
	 * @return Context
	 */
	public static function current( array $values = array() ): Context {
		$ctx = new self();
		$ctx->roles = self::roles( get_current_user_id() );
		if ( function_exists( 'WC' ) && WC()->cart ) {
			$ctx->has_cart = true;
			foreach ( WC()->cart->get_cart() as $item ) {
				$product_id   = (int) ( $item['product_id'] ?? 0 );
				$variation_id = (int) ( $item['variation_id'] ?? 0 );
				if ( $product_id ) {
					$ctx->products[] = $product_id;
				}
				if ( $variation_id ) {
					$ctx->products[] = $variation_id;
				}
				if ( $product_id ) {
					$ctx->categories = array_merge( $ctx->categories, self::product_categories( $product_id ) );
				}
			}
			$ctx->products   = array_values( array_unique( $ctx->products ) );
			$ctx->categories = array_values( array_unique( $ctx->categories ) );
			$ctx->total      = (float) WC()->cart->get_total( 'edit' );
			if ( WC()->session ) {
				$ctx->shipping = array_values( array_filter( array_map( 'strval', (array) WC()->session->get( 'chosen_shipping_methods', array() ) ) ) );
				$ctx->payment  = (string) WC()->session->get( 'chosen_payment_method', '' );
			}
		}
		if ( function_exists( 'WC' ) && WC()->customer ) {
			$ctx->billing_country  = (string) WC()->customer->get_billing_country();
			$ctx->shipping_country = (string) WC()->customer->get_shipping_country();
		}
		$ctx->set_values( $values );
		return $ctx;
	}

	/**
	 * Context of an existing order (order screen, e-mails).
	 *
	 * @param \WC_Order             $order  Order.
	 * @param array<string, string> $values Stored values.
	 * @return Context
	 */
	public static function from_order( \WC_Order $order, array $values ): Context {
		$ctx           = new self();
		$ctx->has_cart = true;
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$ctx->products[] = (int) $item->get_product_id();
			if ( $item->get_variation_id() ) {
				$ctx->products[] = (int) $item->get_variation_id();
			}
			$ctx->categories = array_merge( $ctx->categories, self::product_categories( (int) $item->get_product_id() ) );
		}
		$ctx->categories = array_values( array_unique( $ctx->categories ) );
		$ctx->total      = (float) $order->get_total( 'edit' );
		foreach ( $order->get_shipping_methods() as $rate ) {
			$ctx->shipping[] = $rate->get_method_id() . ':' . $rate->get_instance_id();
		}
		$ctx->payment          = (string) $order->get_payment_method();
		$ctx->billing_country  = (string) $order->get_billing_country();
		$ctx->shipping_country = (string) $order->get_shipping_country();
		$ctx->roles            = self::roles( (int) $order->get_customer_id() );
		$ctx->set_values( $values );
		return $ctx;
	}

	/**
	 * Takes over submitted values; shipping, payment and countries found
	 * among them override the session values.
	 *
	 * @param array<string, mixed> $values Raw values.
	 */
	public function set_values( array $values ): void {
		foreach ( $values as $key => $value ) {
			if ( is_array( $value ) ) {
				$value = implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
			}
			if ( is_bool( $value ) ) {
				$value = $value ? '1' : '';
			}
			$this->values[ (string) $key ] = is_scalar( $value ) ? trim( (string) $value ) : '';
		}
		if ( isset( $this->values['billing_country'] ) && '' !== $this->values['billing_country'] ) {
			$this->billing_country = strtoupper( $this->values['billing_country'] );
		}
		if ( isset( $this->values['shipping_country'] ) && '' !== $this->values['shipping_country'] ) {
			$this->shipping_country = strtoupper( $this->values['shipping_country'] );
		}
		if ( isset( $values['payment_method'] ) && is_scalar( $values['payment_method'] ) && '' !== (string) $values['payment_method'] ) {
			$this->payment = (string) $values['payment_method'];
		}
		if ( isset( $values['shipping_method'] ) ) {
			$methods = array_values( array_filter( array_map( 'strval', (array) $values['shipping_method'] ) ) );
			if ( ! empty( $methods ) ) {
				$this->shipping = $methods;
			}
		}
		if ( '' === $this->shipping_country ) {
			$this->shipping_country = $this->billing_country;
		}
	}

	/**
	 * Category ids of a product including ancestors.
	 *
	 * @param int $product_id Product id.
	 * @return int[]
	 */
	public static function product_categories( int $product_id ): array {
		$ids = wc_get_product_term_ids( $product_id, 'product_cat' );
		$out = array();
		foreach ( $ids as $id ) {
			$out[] = (int) $id;
			foreach ( get_ancestors( (int) $id, 'product_cat', 'taxonomy' ) as $ancestor ) {
				$out[] = (int) $ancestor;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Roles of a user; guest when not logged in.
	 *
	 * @param int $user_id User id.
	 * @return string[]
	 */
	public static function roles( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return array( 'guest' );
		}
		$user = get_userdata( $user_id );
		return $user ? array_values( array_map( 'strval', (array) $user->roles ) ) : array( 'guest' );
	}
}
