<?php
/**
 * Personal data export, erasure and the privacy policy text.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Privacy;

use Beziworld\CheckoutFields\Fields\Labels;
use Beziworld\CheckoutFields\Fields\Values;
use Beziworld\CheckoutFields\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Connects the field values to the WordPress personal data tools.
 */
class Privacy {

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
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'erasers' ) );
		add_action( 'admin_init', array( $this, 'policy' ) );
	}

	/**
	 * Registers the exporter.
	 *
	 * @param mixed $exporters Exporters.
	 * @return mixed
	 */
	public function exporters( $exporters ) {
		if ( is_array( $exporters ) ) {
			$exporters['bwcf'] = array(
				'exporter_friendly_name' => __( 'Checkout fields', 'beziworld-checkout-fields-for-woocommerce' ),
				'callback'               => array( $this, 'export' ),
			);
		}
		return $exporters;
	}

	/**
	 * Registers the eraser.
	 *
	 * @param mixed $erasers Erasers.
	 * @return mixed
	 */
	public function erasers( $erasers ) {
		if ( is_array( $erasers ) ) {
			$erasers['bwcf'] = array(
				'eraser_friendly_name' => __( 'Checkout fields', 'beziworld-checkout-fields-for-woocommerce' ),
				'callback'             => array( $this, 'erase' ),
			);
		}
		return $erasers;
	}

	/**
	 * Orders of an e-mail address, 10 per page.
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Page.
	 * @return \WC_Order[]
	 */
	private function orders( string $email, int $page ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$orders = wc_get_orders(
			array(
				'billing_email' => $email,
				'limit'         => 10,
				'page'          => $page,
				'type'          => 'shop_order',
			)
		);
		return is_array( $orders ) ? $orders : array();
	}

	/**
	 * Exports the values of one e-mail address.
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Page.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export( $email, $page = 1 ): array {
		$email  = (string) $email;
		$page   = max( 1, (int) $page );
		$data   = array();
		$orders = $this->orders( $email, $page );
		foreach ( $orders as $order ) {
			$items = array();
			foreach ( $this->plugin->orders()->values( $order ) as $entry ) {
				$items[] = array(
					'name'  => $entry['label'],
					'value' => $entry['display'],
				);
			}
			if ( ! empty( $items ) ) {
				$data[] = array(
					'group_id'    => 'bwcf-orders',
					'group_label' => __( 'Checkout fields of orders', 'beziworld-checkout-fields-for-woocommerce' ),
					'item_id'     => 'bwcf-order-' . $order->get_id(),
					'data'        => $items,
				);
			}
		}
		$user = 1 === $page ? get_user_by( 'email', $email ) : false;
		if ( $user ) {
			$items = array();
			foreach ( $this->plugin->config()->custom_fields() as $key => $field ) {
				$value = get_user_meta( $user->ID, $key, true );
				if ( is_scalar( $value ) && '' !== (string) $value ) {
					$items[] = array(
						'name'  => wp_strip_all_tags( Labels::label( $field ) ),
						'value' => Values::display( $field, (string) $value ),
					);
				}
			}
			if ( ! empty( $items ) ) {
				$data[] = array(
					'group_id'    => 'bwcf-customer',
					'group_label' => __( 'Checkout fields of the customer', 'beziworld-checkout-fields-for-woocommerce' ),
					'item_id'     => 'bwcf-user-' . $user->ID,
					'data'        => $items,
				);
			}
		}
		return array(
			'data' => $data,
			'done' => count( $orders ) < 10,
		);
	}

	/**
	 * Erases the values of one e-mail address.
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Page.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( $email, $page = 1 ): array {
		$email   = (string) $email;
		$page    = max( 1, (int) $page );
		$removed = false;
		$orders  = $this->orders( $email, $page );
		foreach ( $orders as $order ) {
			if ( ! empty( $this->plugin->orders()->values( $order ) ) ) {
				$this->plugin->orders()->anonymize( $order );
				$order->save();
				$removed = true;
			}
		}
		$user = 1 === $page ? get_user_by( 'email', $email ) : false;
		if ( $user ) {
			foreach ( array_keys( $this->plugin->config()->custom_fields() ) as $key ) {
				if ( '' !== (string) get_user_meta( $user->ID, $key, true ) ) {
					delete_user_meta( $user->ID, $key );
					$removed = true;
				}
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $orders ) < 10,
		);
	}

	/**
	 * Suggested privacy policy text.
	 */
	public function policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Beziworld - Checkout Fields for WooCommerce', 'beziworld-checkout-fields-for-woocommerce' ),
			wp_kses_post( wpautop( __( 'The checkout of this store asks for additional information configured by the store owner. The answers are stored with the order and, for registered customers who agree to it, in the customer account, and are used to fulfil the order. Files sent through the checkout are stored in a private directory on this server and are available only to the store staff and, through expiring links, to the customer. The plugin sends no data to third parties. The data can be exported and erased with the WordPress personal data tools.', 'beziworld-checkout-fields-for-woocommerce' ) ) )
		);
	}
}
