<?php
/**
 * Field values of orders: reading, order screen, e-mails, customer pages, REST.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Order;

use Beziworld\CheckoutFields\Checkout\Classic;
use Beziworld\CheckoutFields\Config\Settings;
use Beziworld\CheckoutFields\Fields\Labels;
use Beziworld\CheckoutFields\Fields\Types;
use Beziworld\CheckoutFields\Fields\Values;
use Beziworld\CheckoutFields\Support\Input;
use Beziworld\CheckoutFields\Files\Uploads;
use Beziworld\CheckoutFields\Plugin;
use Beziworld\CheckoutFields\Support\Templates;
use Beziworld\CheckoutFields\Validation\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Every value is stored as order meta "_" + field name through the
 * WooCommerce CRUD API, so it works with HPOS and with the posts storage.
 */
class OrderFields {

	public const NONCE = 'bwcf_order_fields';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Orders already printed on the current page.
	 *
	 * @var array<int, bool>
	 */
	private $printed = array();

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
		add_filter( 'woocommerce_admin_billing_fields', array( $this, 'admin_billing' ), 20, 3 );
		add_filter( 'woocommerce_admin_shipping_fields', array( $this, 'admin_shipping' ), 20, 3 );
		add_action( 'add_meta_boxes', array( $this, 'meta_box' ), 30 );
		add_action( 'woocommerce_process_shop_order_meta', array( $this, 'save_meta_box' ), 50, 2 );
		add_action( 'woocommerce_email_after_order_table', array( $this, 'email' ), 15, 4 );
		add_action( 'woocommerce_order_details_after_customer_details', array( $this, 'customer_view' ), 20 );
		add_action( 'woocommerce_thankyou', array( $this, 'thankyou' ), 20 );
		add_filter( 'woocommerce_rest_prepare_shop_order_object', array( $this, 'rest_prepare' ), 10, 3 );
		add_action( 'woocommerce_rest_insert_shop_order_object', array( $this, 'rest_insert' ), 10, 3 );
		add_action( 'woocommerce_before_delete_order', array( $this, 'delete_files' ), 10, 2 );
		add_action( 'woocommerce_privacy_remove_order_personal_data', array( $this, 'anonymize' ) );
		if ( Settings::get( 'order_column' ) ) {
			add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'columns' ), 20 );
			add_filter( 'manage_edit-shop_order_columns', array( $this, 'columns' ), 20 );
			add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'column' ), 10, 2 );
			add_action( 'manage_shop_order_posts_custom_column', array( $this, 'column' ), 10, 2 );
		}
	}

	/**
	 * Values of the configured fields stored on an order.
	 *
	 * @param \WC_Order $order   Order.
	 * @param string    $context Display flag to require (admin, emails, thankyou) or an empty string for all.
	 * @return array<int, array<string, mixed>> Entries: key, label, value, display, section, type, file.
	 */
	public function values( \WC_Order $order, string $context = '' ): array {
		$out = array();
		foreach ( $this->plugin->config()->custom_fields() as $key => $field ) {
			if ( '' !== $context && empty( $field['display'][ $context ] ) ) {
				continue;
			}
			$value = $order->get_meta( '_' . $key, true );
			$value = is_scalar( $value ) ? (string) $value : '';
			if ( '' === $value ) {
				continue;
			}
			$file  = 'file' === $field['type'] ? Uploads::record( $order, $key ) : null;
			$out[] = array(
				'key'     => $key,
				'label'   => wp_strip_all_tags( Labels::label( $field ) ),
				'value'   => $value,
				'display' => null !== $file ? (string) $file['name'] : Values::display( $field, $value ),
				'section' => (string) $field['section'],
				'type'    => (string) $field['type'],
				'file'    => $file,
			);
		}

		/**
		 * Filters the field values of an order shown on the order screen,
		 * in e-mails, on customer pages, in REST responses and exports.
		 *
		 * @param array<int, array<string, mixed>> $out     Entries.
		 * @param \WC_Order                        $order   Order.
		 * @param string                           $context Context.
		 */
		return (array) apply_filters( 'bwcf/order_fields', $out, $order, $context );
	}

	/**
	 * Billing fields on the order screen.
	 *
	 * @param mixed $fields  Fields.
	 * @param mixed $order   Order.
	 * @param mixed $context Context.
	 * @return mixed
	 */
	public function admin_billing( $fields, $order = null, $context = 'edit' ) {
		unset( $order, $context );
		return $this->admin_address( 'billing', $fields );
	}

	/**
	 * Shipping fields on the order screen.
	 *
	 * @param mixed $fields  Fields.
	 * @param mixed $order   Order.
	 * @param mixed $context Context.
	 * @return mixed
	 */
	public function admin_shipping( $fields, $order = null, $context = 'edit' ) {
		unset( $order, $context );
		return $this->admin_address( 'shipping', $fields );
	}

	/**
	 * Adds the custom address fields to the editable address of the order screen.
	 *
	 * @param string $section Section.
	 * @param mixed  $fields  Fields.
	 * @return mixed
	 */
	private function admin_address( string $section, $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}
		return Classic::guard(
			function () use ( $section, $fields ) {
				foreach ( $this->plugin->config()->custom_fields() as $key => $field ) {
					if ( $field['section'] !== $section || 0 !== strpos( $key, $section . '_' ) || empty( $field['display']['admin'] ) || 'file' === $field['type'] ) {
						continue;
					}
					$name = substr( $key, strlen( $section ) + 1 );
					if ( isset( $fields[ $name ] ) ) {
						continue;
					}
					$fields[ $name ] = $this->admin_field( $field );
				}
				return $fields;
			},
			$fields
		);
	}

	/**
	 * Admin field definition of a configured field.
	 *
	 * @param array<string, mixed> $field Field.
	 * @return array<string, mixed>
	 */
	private function admin_field( array $field ): array {
		$def = array(
			'label'         => wp_strip_all_tags( Labels::label( $field ) ),
			'show'          => true,
			'wrapper_class' => 'form-field-wide',
		);
		if ( in_array( $field['type'], array( 'select', 'radio' ), true ) ) {
			$def['type']    = 'select';
			$def['options'] = array( '' => '' );
			foreach ( $field['options'] as $option ) {
				$def['options'][ (string) $option['value'] ] = Labels::option( $field, $option );
			}
		} elseif ( in_array( $field['type'], array( 'checkbox', 'consent' ), true ) ) {
			$def['type']    = 'select';
			$def['options'] = array(
				''  => __( 'No', 'beziworld-checkout-fields-for-woocommerce' ),
				'1' => __( 'Yes', 'beziworld-checkout-fields-for-woocommerce' ),
			);
		} elseif ( 'textarea' === $field['type'] ) {
			$def['type'] = 'textarea';
		}
		return $def;
	}

	/**
	 * Adds the meta box with order fields, custom sections and files.
	 */
	public function meta_box(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'bwcf-order-fields', __( 'Checkout fields', 'beziworld-checkout-fields-for-woocommerce' ), array( $this, 'render_meta_box' ), $screen, 'normal', 'default' );
		}
	}

	/**
	 * Fields shown in the meta box: everything except address fields that the address panels already edit.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function box_fields(): array {
		return array_filter(
			$this->plugin->config()->custom_fields(),
			static function ( $field ) {
				if ( empty( $field['display']['admin'] ) ) {
					return false;
				}
				$address = in_array( $field['section'], array( 'billing', 'shipping' ), true ) && 0 === strpos( $field['key'], $field['section'] . '_' );
				return ! $address || 'file' === $field['type'];
			}
		);
	}

	/**
	 * Prints the meta box.
	 *
	 * @param mixed $post_or_order Post (posts storage) or order (HPOS).
	 */
	public function render_meta_box( $post_or_order ): void {
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order instanceof \WP_Post ? $post_or_order->ID : 0 );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$fields = $this->box_fields();
		$values = array();
		$files  = array();
		foreach ( $fields as $key => $field ) {
			$value          = $order->get_meta( '_' . $key, true );
			$values[ $key ] = is_scalar( $value ) ? (string) $value : '';
			if ( 'file' === $field['type'] ) {
				$record        = Uploads::record( $order, $key );
				$files[ $key ] = null === $record ? null : array(
					'name' => (string) $record['name'],
					'size' => size_format( (int) $record['size'] ),
					'url'  => Uploads::url( (int) $order->get_id(), $key, 1 ),
				);
			}
		}
		Templates::render(
			'admin/order-fields.php',
			array(
				'fields' => $fields,
				'values' => $values,
				'files'  => $files,
				'nonce'  => self::NONCE,
			)
		);
	}

	/**
	 * Saves the meta box.
	 *
	 * @param int   $order_id Order id.
	 * @param mixed $order    Order (HPOS) or post.
	 */
	public function save_meta_box( $order_id, $order = null ): void {
		if ( ! isset( $_POST['bwcf_order_fields_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bwcf_order_fields_nonce'] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_shop_order', (int) $order_id ) && ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$order = $order instanceof \WC_Order ? $order : wc_get_order( (int) $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; sanitised by Input::clean().
		$posted = isset( $_POST['bwcf_order'] ) && is_array( $_POST['bwcf_order'] ) ? Input::clean( wp_unslash( $_POST['bwcf_order'] ) ) : array();
		$errors = $this->update( $order, $posted, array_keys( $this->box_fields() ) );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Keys are sanitised below.
		$remove = isset( $_POST['bwcf_remove_file'] ) && is_array( $_POST['bwcf_remove_file'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['bwcf_remove_file'] ) ) : array();
		foreach ( $remove as $key ) {
			$this->remove_file( $order, $key );
		}
		$order->save();
		foreach ( $errors as $error ) {
			if ( class_exists( 'WC_Admin_Meta_Boxes' ) ) {
				\WC_Admin_Meta_Boxes::add_error( $error );
			}
		}
	}

	/**
	 * Updates field values of an order with validation.
	 *
	 * @param \WC_Order            $order   Order.
	 * @param array<string, mixed> $posted  Key => raw value.
	 * @param string[]             $allowed Keys that may be changed.
	 * @return string[] Validation errors; invalid values are not stored.
	 */
	public function update( \WC_Order $order, array $posted, array $allowed ): array {
		$errors = array();
		foreach ( $posted as $key => $raw ) {
			$key   = sanitize_key( (string) $key );
			$field = $this->plugin->config()->field( $key );
			if ( null === $field || ! in_array( $key, $allowed, true ) || 'file' === $field['type'] || ! Types::stores( (string) $field['type'] ) ) {
				continue;
			}
			$value   = Values::normalize( $field, $raw );
			$country = 0 === strpos( $key, 'shipping_' ) ? $order->get_shipping_country() : $order->get_billing_country();
			$error   = Validator::validate( $field, $value, (string) $country );
			if ( '' !== $error ) {
				$errors[] = $error;
				continue;
			}
			if ( '' === $value ) {
				$order->delete_meta_data( '_' . $key );
			} else {
				$order->update_meta_data( '_' . $key, $value );
			}
		}
		return $errors;
	}

	/**
	 * Removes a stored file.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $key   Field key.
	 */
	private function remove_file( \WC_Order $order, string $key ): void {
		$record = Uploads::record( $order, $key );
		$base   = $this->plugin->uploads()->base();
		if ( null !== $record && '' !== $base && false === strpos( (string) $record['path'], '..' ) && is_file( $base . $record['path'] ) ) {
			wp_delete_file( $base . $record['path'] );
		}
		$order->delete_meta_data( Uploads::META_FILE . $key );
		$order->delete_meta_data( '_' . $key );
	}

	/**
	 * Prints the fields in e-mails.
	 *
	 * @param mixed $order         Order.
	 * @param mixed $sent_to_admin Whether the e-mail goes to the store.
	 * @param mixed $plain_text    Plain text e-mail.
	 * @param mixed $email         E-mail object.
	 */
	public function email( $order, $sent_to_admin = false, $plain_text = false, $email = null ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$entries = $this->values( $order, 'emails' );
		if ( empty( $entries ) ) {
			return;
		}
		$links = $sent_to_admin && Settings::get( 'admin_file_mail' );
		foreach ( $entries as $i => $entry ) {
			$entries[ $i ]['url'] = $links && ! empty( $entry['file'] ) ? Uploads::url( (int) $order->get_id(), (string) $entry['key'] ) : '';
		}
		Templates::render(
			$plain_text ? 'emails/plain/fields.php' : 'emails/fields.php',
			array(
				'order'         => $order,
				'entries'       => $entries,
				'sent_to_admin' => (bool) $sent_to_admin,
				'email'         => $email,
			)
		);
	}

	/**
	 * Prints the fields on the thank you page and in My Account.
	 *
	 * @param mixed $order Order.
	 */
	public function customer_view( $order ): void {
		if ( ! $order instanceof \WC_Order || isset( $this->printed[ $order->get_id() ] ) ) {
			return;
		}
		$this->printed[ $order->get_id() ] = true;
		$entries = $this->values( $order, 'thankyou' );
		if ( empty( $entries ) ) {
			return;
		}
		$own = (int) $order->get_customer_id() > 0 && (int) $order->get_customer_id() === get_current_user_id();
		foreach ( $entries as $i => $entry ) {
			$entries[ $i ]['url'] = $own && ! empty( $entry['file'] ) ? Uploads::url( (int) $order->get_id(), (string) $entry['key'], 1 ) : '';
		}
		Templates::render(
			'order/fields.php',
			array(
				'order'   => $order,
				'entries' => $entries,
			)
		);
	}

	/**
	 * Thank you page of block themes, where the order details template is not used.
	 *
	 * @param mixed $order_id Order id.
	 */
	public function thankyou( $order_id ): void {
		$order = wc_get_order( absint( $order_id ) );
		if ( $order instanceof \WC_Order ) {
			$this->customer_view( $order );
		}
	}

	/**
	 * Adds the values to the REST order response.
	 *
	 * @param mixed $response Response.
	 * @param mixed $order    Order.
	 * @param mixed $request  Request.
	 * @return mixed
	 */
	public function rest_prepare( $response, $order, $request ) {
		unset( $request );
		if ( ! $response instanceof \WP_REST_Response || ! $order instanceof \WC_Order ) {
			return $response;
		}
		$data   = $response->get_data();
		$fields = array();
		foreach ( $this->values( $order ) as $entry ) {
			$fields[] = array(
				'key'     => $entry['key'],
				'label'   => $entry['label'],
				'value'   => $entry['value'],
				'display' => $entry['display'],
				'section' => $entry['section'],
				'type'    => $entry['type'],
				'file'    => empty( $entry['file'] ) ? null : array(
					'name' => (string) $entry['file']['name'],
					'size' => (int) $entry['file']['size'],
					'url'  => Uploads::url( (int) $order->get_id(), (string) $entry['key'], 1 ),
				),
			);
		}
		$data['bwcf_fields'] = $fields;
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Accepts "bwcf_fields": { key: value } in REST order updates.
	 *
	 * @param mixed $order    Order.
	 * @param mixed $request  Request.
	 * @param mixed $creating Whether the order is created.
	 */
	public function rest_insert( $order, $request, $creating = false ): void {
		unset( $creating );
		if ( ! $order instanceof \WC_Order || ! $request instanceof \WP_REST_Request ) {
			return;
		}
		$posted = $request->get_param( 'bwcf_fields' );
		if ( ! is_array( $posted ) ) {
			return;
		}
		$this->update( $order, $posted, array_keys( $this->plugin->config()->custom_fields() ) );
		$order->save();
	}

	/**
	 * Deletes the files of an order that is deleted.
	 *
	 * @param mixed $order_id Order id.
	 * @param mixed $order    Order.
	 */
	public function delete_files( $order_id, $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( absint( $order_id ) );
		if ( $order instanceof \WC_Order ) {
			$this->plugin->uploads()->delete_for_order( $order );
		}
	}

	/**
	 * Removes field values when WooCommerce anonymises an order.
	 *
	 * @param mixed $order Order.
	 */
	public function anonymize( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$this->plugin->uploads()->delete_for_order( $order );
		foreach ( array_keys( $this->plugin->config()->custom_fields() ) as $key ) {
			$order->delete_meta_data( '_' . $key );
		}
	}

	/**
	 * Adds the order list column.
	 *
	 * @param mixed $columns Columns.
	 * @return mixed
	 */
	public function columns( $columns ) {
		if ( is_array( $columns ) ) {
			$columns['bwcf_fields'] = __( 'Checkout fields', 'beziworld-checkout-fields-for-woocommerce' );
		}
		return $columns;
	}

	/**
	 * Prints the order list column.
	 *
	 * @param mixed $column Column.
	 * @param mixed $order  Order or post id.
	 */
	public function column( $column, $order ): void {
		if ( 'bwcf_fields' !== $column ) {
			return;
		}
		$order = $order instanceof \WC_Order ? $order : wc_get_order( absint( $order ) );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$parts = array();
		foreach ( array_slice( $this->values( $order, 'admin' ), 0, 4 ) as $entry ) {
			$parts[] = '<strong>' . esc_html( $entry['label'] ) . ':</strong> ' . esc_html( wp_html_excerpt( (string) $entry['display'], 40, '...' ) );
		}
		echo wp_kses_post( implode( '<br>', $parts ) );
	}
}
