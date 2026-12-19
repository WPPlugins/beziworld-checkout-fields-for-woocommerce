<?php
/**
 * Checkout block integration.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Checkout;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Beziworld\CheckoutFields\Conditions\BlockRules;
use Beziworld\CheckoutFields\Conditions\Context;
use Beziworld\CheckoutFields\Conditions\Evaluator;
use Beziworld\CheckoutFields\Config\Settings;
use Beziworld\CheckoutFields\Fields\Builder;
use Beziworld\CheckoutFields\Fields\Labels;
use Beziworld\CheckoutFields\Fields\Types;
use Beziworld\CheckoutFields\Fields\Values;
use Beziworld\CheckoutFields\Files\Uploads;
use Beziworld\CheckoutFields\Plugin;
use Beziworld\CheckoutFields\Support\Log;
use Beziworld\CheckoutFields\Validation\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the configured fields with the WooCommerce Additional Checkout
 * Fields API, applies core field changes through the country locale, and
 * keeps the values in the same order meta the classic checkout writes.
 *
 * Mapping of the configuration to the API:
 * - billing and shipping fields: location "address" (WooCommerce shows one
 *   address field in both address forms and stores it per address);
 * - order fields and custom sections: location "order" (or "contact");
 * - types the API lacks are registered as text fields and enhanced in the
 *   browser (number, e-mail, phone, URL, time, colour, multi-checkbox,
 *   multi-select, file); radio buttons become a select;
 * - headings, information texts and hidden values are not registered; hidden
 *   values are stored when the order is placed.
 */
class Blocks {

	public const NS = 'bwcf';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Registered fields: configured key => array( block id, location ).
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private $registered = array();

	/**
	 * Cached core field changes.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private $core_cache = null;

	/**
	 * Cached result of active().
	 *
	 * @var bool|null
	 */
	private $active = null;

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
		// After WooCommerce registered its taxonomies (init, priority 5), so category rules can be expanded.
		add_action( 'init', array( $this, 'register_fields' ), 20 );
		add_filter( 'woocommerce_get_country_locale_default', array( $this, 'locale_default' ), 1000 );
		add_filter( 'woocommerce_get_country_locale', array( $this, 'locale' ), 1000 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'update_order' ), 20, 2 );
		add_action( 'woocommerce_set_additional_field_value', array( $this, 'mirror_customer' ), 10, 4 );
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->register_update_callback();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'register_update_callback' ) );
		}
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 20 );
		add_filter( 'render_block_woocommerce/checkout', array( $this, 'on_render' ) );
		add_filter( 'woocommerce_admin_billing_fields', array( $this, 'drop_admin_duplicates' ), 30 );
		add_filter( 'woocommerce_admin_shipping_fields', array( $this, 'drop_admin_duplicates' ), 30 );
		add_action( 'bwcf/config_saved', array( $this, 'flush' ) );
	}

	/**
	 * Clears cached state after the configuration or the settings change.
	 */
	public function flush(): void {
		$this->core_cache = null;
		$this->active     = null;
	}

	/**
	 * Whether the checkout block integration is used.
	 *
	 * @return bool
	 */
	public function active(): bool {
		if ( null !== $this->active ) {
			return $this->active;
		}
		$mode = (string) Settings::get( 'block_mode' );
		if ( Classic::off() || 'never' === $mode || ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			$this->active = false;
		} elseif ( 'always' === $mode ) {
			$this->active = true;
		} else {
			$this->active = self::checkout_uses_block();
		}

		/**
		 * Filters whether the fields are registered in the checkout block.
		 *
		 * @param bool $active Active.
		 */
		$this->active = (bool) apply_filters( 'bwcf/blocks_active', $this->active );
		return $this->active;
	}

	/**
	 * Whether the checkout page contains the checkout block.
	 *
	 * @return bool
	 */
	public static function checkout_uses_block(): bool {
		$page_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'checkout' ) : 0;
		if ( $page_id <= 0 ) {
			return false;
		}
		$post = get_post( $page_id );
		return $post instanceof \WP_Post && has_block( 'woocommerce/checkout', $post );
	}

	/**
	 * Registered fields.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function registered(): array {
		return $this->registered;
	}

	/**
	 * Block field id and location of a configured field.
	 *
	 * @param array<string, mixed> $field Field with its section.
	 * @return array{0: string, 1: string}
	 */
	public function target( array $field ): array {
		$section  = (string) $field['section'];
		$key      = (string) $field['key'];
		$location = (string) $field['block']['location'];
		if ( 'auto' === $location ) {
			if ( in_array( $section, array( 'billing', 'shipping' ), true ) ) {
				$location = 'address';
			} else {
				$custom   = $this->plugin->config()->section( $section );
				$location = null !== $custom && ! empty( $custom['custom'] ) && 'contact' === ( $custom['block_location'] ?? '' ) ? 'contact' : 'order';
			}
		}
		$base = $key;
		if ( 'address' === $location ) {
			foreach ( array( 'billing_', 'shipping_' ) as $prefix ) {
				if ( 0 === strpos( $key, $prefix ) ) {
					$base = substr( $key, strlen( $prefix ) );
				}
			}
		}
		return array( self::NS . '/' . str_replace( '_', '-', $base ), $location );
	}

	/**
	 * Registers the fields.
	 */
	public function register_fields(): void {
		if ( ! $this->active() ) {
			return;
		}
		$rules = BlockRules::supported();
		$plan  = array();
		foreach ( $this->plugin->config()->custom_fields() as $key => $field ) {
			$def = Types::get( (string) $field['type'] );
			if ( null === $def || '' === (string) $def['block'] ) {
				continue;
			}
			list( $id, $location ) = $this->target( $field );
			$this->registered[ $key ] = array( $id, $location );
			if ( ! isset( $plan[ $id ] ) ) {
				$plan[ $id ] = array( $field, $location, $def );
			}
		}
		$translator = new BlockRules( $this->plugin->config(), $this->registered );
		foreach ( $plan as $id => $entry ) {
			list( $field, $location, $def ) = $entry;
			Classic::guard(
				function () use ( $id, $field, $location, $def, $rules, $translator ) {
					$options = $this->options( (string) $id, $field, $location, $def );
					if ( Evaluator::has_rules( $field ) ) {
						$schema = $rules ? $translator->options( $field ) : null;
						if ( null === $schema ) {
							$options['required'] = false;
						} elseif ( true === $schema['hidden'] ) {
							// Never visible for this visitor (for example a role rule); WooCommerce does not accept a constant hidden flag.
							foreach ( $this->registered as $key => $target ) {
								if ( $target[0] === $id ) {
									unset( $this->registered[ $key ] );
								}
							}
							return;
						} else {
							if ( false !== $schema['hidden'] ) {
								$options['hidden'] = $schema['hidden'];
							}
							$options['required'] = $schema['required'];
						}
					}

					/**
					 * Filters the options passed to woocommerce_register_additional_checkout_field().
					 *
					 * @param array<string, mixed> $options Options.
					 * @param array<string, mixed> $field   Configured field.
					 */
					$options = (array) apply_filters( 'bwcf/block_field', $options, $field );
					woocommerce_register_additional_checkout_field( $options );
				},
				null
			);
		}
	}

	/**
	 * Registration options of one field.
	 *
	 * @param string               $id       Block id.
	 * @param array<string, mixed> $field    Field.
	 * @param string               $location Location.
	 * @param array<string, mixed> $def      Type definition.
	 * @return array<string, mixed>
	 */
	private function options( string $id, array $field, string $location, array $def ): array {
		$type    = (string) $field['type'];
		$label   = wp_strip_all_tags( Labels::label( $field ) );
		$attrs   = array(
			'data-bwcf-key'  => (string) $field['key'],
			'data-bwcf-type' => '' !== (string) $def['enhance'] ? (string) $def['enhance'] : $type,
		);
		$v       = $field['validation'];
		if ( (int) $v['max_length'] > 0 ) {
			$attrs['maxLength'] = (int) $v['max_length'];
		}
		if ( 'regex' === $v['rule'] && '' !== (string) $v['pattern'] ) {
			$attrs['pattern'] = (string) $v['pattern'];
		}
		if ( 'color' === $type ) {
			$attrs['pattern'] = '#[0-9a-fA-F]{6}';
		}
		if ( 'time' === $type ) {
			$attrs['pattern'] = '([01][0-9]|2[0-3]):[0-5][0-9]';
		}
		$options = array(
			'id'                         => $id,
			'label'                      => '' !== $label ? $label : (string) $field['key'],
			'location'                   => $location,
			'type'                       => (string) $def['block'],
			'required'                   => ! empty( $field['required'] ),
			'show_in_order_confirmation' => false,
			'attributes'                 => $attrs,
			'sanitize_callback'          => static function ( $value ) use ( $field ) {
				return Values::normalize( $field, $value );
			},
			'validate_callback'          => function ( $value ) use ( $field ) {
				return $this->validate_value( $field, $value );
			},
		);
		if ( 'checkbox' === $def['block'] ) {
			$options['optionalLabel'] = $options['label'];
		}
		if ( 'consent' === $type && '' !== (string) $field['consent']['url'] ) {
			$text                                       = Labels::text( (string) $field['consent']['link_text'], $field['key'] . '.link_text' );
			$options['attributes']['data-bwcf-link']    = (string) $field['consent']['url'];
			$options['attributes']['data-bwcf-link-text'] = '' !== $text ? $text : __( 'Read more', 'beziworld-checkout-fields-for-woocommerce' );
		}
		if ( Types::has_options( $type ) ) {
			$list = array();
			foreach ( $field['options'] as $option ) {
				$list[] = array(
					'value' => (string) $option['value'],
					'label' => Labels::option( $field, $option ) . Builder::price_suffix( $field, (float) $option['price'] ),
				);
			}
			if ( 'select' === $def['block'] ) {
				$options['options'] = $list;
				if ( '' !== (string) $field['placeholder'] ) {
					$options['placeholder'] = Labels::text( (string) $field['placeholder'], $field['key'] . '.placeholder' );
				}
			} else {
				$options['attributes']['data-bwcf-options'] = (string) wp_json_encode( $list );
			}
		}
		if ( 'date' === $def['block'] ) {
			if ( '' !== $v['min'] ) {
				$options['min'] = Validator::relative_date( (string) $v['min'] );
			}
			if ( '' !== $v['max'] ) {
				$options['max'] = Validator::relative_date( (string) $v['max'] );
			}
		}
		return $options;
	}

	/**
	 * Validation callback of a block field.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @return true|\WP_Error
	 */
	public function validate_value( array $field, $value ) {
		$value = Values::normalize( $field, $value );
		if ( '' === $value ) {
			return true;
		}
		if ( 'file' === $field['type'] ) {
			$claim = $this->plugin->uploads()->claim( $value, (string) $field['key'] );
			return is_wp_error( $claim ) ? $claim : true;
		}
		$error = Validator::validate( $field, $value, '' );
		return '' === $error ? true : new \WP_Error( 'bwcf_invalid_' . $field['key'], $error );
	}

	/**
	 * Values of the configured fields in a Store API checkout request.
	 *
	 * @param \WP_REST_Request|mixed $request Request.
	 * @return array<string, mixed> Key => raw value, plus billing_/shipping_ core values.
	 */
	public function request_values( $request ): array {
		$values = array();
		if ( ! $request instanceof \WP_REST_Request ) {
			return $values;
		}
		$billing    = (array) $request->get_param( 'billing_address' );
		$shipping   = (array) $request->get_param( 'shipping_address' );
		$additional = (array) $request->get_param( 'additional_fields' );
		foreach ( $billing as $name => $value ) {
			$values[ 'billing_' . $name ] = $value;
		}
		foreach ( $shipping as $name => $value ) {
			$values[ 'shipping_' . $name ] = $value;
		}
		foreach ( $this->registered as $key => $target ) {
			list( $id, $location ) = $target;
			$section = $this->plugin->config()->section_of( $key );
			if ( 'address' === $location ) {
				$source = 'shipping' === $section ? $shipping : $billing;
				if ( array_key_exists( $id, $source ) ) {
					$values[ $key ] = $source[ $id ];
				}
			} elseif ( array_key_exists( $id, $additional ) ) {
				$values[ $key ] = $additional[ $id ];
			}
		}
		$values['payment_method'] = (string) $request->get_param( 'payment_method' );
		$values['customer_note']  = (string) $request->get_param( 'customer_note' );
		return $values;
	}

	/**
	 * Applies conditions, stores values and fees when an order is placed with the block.
	 *
	 * @param \WC_Order        $order   Order.
	 * @param \WP_REST_Request $request Request.
	 * @throws RouteException When a required conditional field is empty or a file is missing.
	 */
	public function update_order( $order, $request ): void {
		if ( ! $order instanceof \WC_Order || ! $this->active() ) {
			return;
		}
		$raw    = $this->request_values( $request );
		$ctx    = Context::current( $raw );
		$ctx->shipping = array();
		foreach ( $order->get_shipping_methods() as $rate ) {
			$ctx->shipping[] = $rate->get_method_id() . ':' . $rate->get_instance_id();
		}
		$values = array();
		$error  = '';
		foreach ( $this->plugin->config()->custom_fields() as $key => $field ) {
			if ( 'hidden' === $field['type'] ) {
				$values[ $key ] = Labels::text( (string) $field['default'], $key . '.default' );
				continue;
			}
			if ( ! isset( $this->registered[ $key ] ) ) {
				continue;
			}
			$value = array_key_exists( $key, $raw ) ? Values::normalize( $field, $raw[ $key ] ) : '';
			$state = $this->plugin->evaluator()->state( $field, $ctx );
			if ( ! $state['visible'] ) {
				continue;
			}
			if ( $state['required'] && '' === $value && '' === $error ) {
				/* translators: %s: field label. */
				$error = sprintf( __( '%s is a required field.', 'beziworld-checkout-fields-for-woocommerce' ), wp_strip_all_tags( Labels::label( $field ) ) );
			}
			$values[ $key ] = $value;
		}
		if ( '' !== $error ) {
			throw new RouteException( 'bwcf_required', esc_html( $error ), 400 );
		}
		foreach ( $values as $key => $value ) {
			$field = $this->plugin->config()->field( $key );
			if ( null !== $field && 'file' === $field['type'] && '' !== $value ) {
				$claim = $this->plugin->uploads()->claim( (string) $value, $key );
				if ( is_wp_error( $claim ) ) {
					throw new RouteException( 'bwcf_file', esc_html( $claim->get_error_message() ), 400 );
				}
			}
		}
		Classic::guard(
			function () use ( $order, $values ) {
				$this->plugin->classic()->store( $order, $values );
				$this->plugin->fees()->sync_order( $order, $values );
				if ( $order->get_customer_id() ) {
					$this->plugin->account()->save_values( (int) $order->get_customer_id(), $values );
				}
				$order->save();
			},
			null
		);
	}

	/**
	 * Mirrors block values saved on customers into the plugin meta keys.
	 *
	 * @param string   $id        Block field id.
	 * @param mixed    $value     Value.
	 * @param string   $group     billing, shipping or other.
	 * @param \WC_Data $wc_object Order or customer.
	 */
	public function mirror_customer( $id, $value, $group, $wc_object ): void {
		if ( ! $wc_object instanceof \WC_Customer || 0 !== strpos( (string) $id, self::NS . '/' ) ) {
			return;
		}
		foreach ( $this->registered as $key => $target ) {
			if ( $target[0] !== $id ) {
				continue;
			}
			$section = $this->plugin->config()->section_of( $key );
			if ( 'address' === $target[1] && $section !== $group ) {
				continue;
			}
			$field = $this->plugin->config()->field( $key );
			if ( null === $field ) {
				continue;
			}
			if ( in_array( $section, array( 'billing', 'shipping' ), true ) || ! empty( $field['display']['user_meta'] ) ) {
				$wc_object->update_meta_data( $key, Values::normalize( $field, $value ) );
			}
		}
	}

	/**
	 * Store API cart update callback used by the block script for fees.
	 */
	public function register_update_callback(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}
		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => self::NS,
				'callback'  => function ( $data ) {
					$values = is_array( $data ) && isset( $data['values'] ) && is_array( $data['values'] ) ? $data['values'] : array();
					$this->plugin->fees()->remember( $values );
				},
			)
		);
	}

	/**
	 * Hides the duplicate entries WooCommerce adds for block fields on the
	 * order screen; the plugin shows these values itself.
	 *
	 * @param mixed $fields Admin fields.
	 * @return mixed
	 */
	public function drop_admin_duplicates( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}
		foreach ( array_keys( $fields ) as $key ) {
			if ( preg_match( '#^_wc_(billing|shipping|other)/' . self::NS . '/#', (string) $key ) ) {
				unset( $fields[ $key ] );
			}
		}
		return $fields;
	}

	/**
	 * Core address fields with editor changes, read from the billing section.
	 *
	 * @return array<string, array<string, mixed>> Locale key => changes.
	 */
	private function core_changes(): array {
		if ( Classic::off() ) {
			return array();
		}
		if ( null !== $this->core_cache ) {
			return $this->core_cache;
		}
		$cache   = array();
		$section = $this->plugin->config()->section( 'billing' );
		if ( null === $section ) {
			return $cache;
		}
		$defaults = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_default_address_fields() : array();
		$order    = array();
		$priority = array();
		$position = 0;
		foreach ( $section['fields'] as $field ) {
			$position += 10;
			if ( 'core' === $field['origin'] && 0 === strpos( (string) $field['key'], 'billing_' ) ) {
				$name              = substr( (string) $field['key'], 8 );
				$order[]           = $name;
				$priority[ $name ] = $position;
			}
		}
		$default_order = array_keys( $defaults );
		usort(
			$default_order,
			static function ( $a, $b ) use ( $defaults ) {
				return (int) ( $defaults[ $a ]['priority'] ?? 0 ) <=> (int) ( $defaults[ $b ]['priority'] ?? 0 );
			}
		);
		$reordered = array_values( array_intersect( $default_order, $order ) ) !== array_values( array_intersect( $order, $default_order ) );
		foreach ( $section['fields'] as $field ) {
			if ( 'core' !== $field['origin'] || 0 !== strpos( (string) $field['key'], 'billing_' ) ) {
				continue;
			}
			$name = substr( (string) $field['key'], 8 );
			if ( 'email' === $name || ! isset( $defaults[ $name ] ) ) {
				continue;
			}
			$change = array();
			if ( $reordered ) {
				$change['priority'] = $priority[ $name ];
			}
			if ( empty( $field['enabled'] ) && 'country' !== $name ) {
				$change['hidden']   = true;
				$change['required'] = false;
			} else {
				if ( ! empty( $field['required'] ) !== ! empty( $defaults[ $name ]['required'] ) ) {
					$change['required'] = ! empty( $field['required'] );
				}
				if ( '' !== (string) $field['label'] ) {
					$change['label'] = wp_strip_all_tags( Labels::label( $field ) );
				}
			}
			if ( ! empty( $change ) ) {
				$cache[ $name ] = $change;
			}
		}
		$this->core_cache = $cache;
		return $cache;
	}

	/**
	 * Applies editor changes to the default locale.
	 *
	 * @param mixed $fields Default address fields.
	 * @return mixed
	 */
	public function locale_default( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}
		return Classic::guard(
			function () use ( $fields ) {
				foreach ( $this->core_changes() as $name => $change ) {
					if ( isset( $fields[ $name ] ) && is_array( $fields[ $name ] ) ) {
						$fields[ $name ] = array_merge( $fields[ $name ], $change );
					}
				}
				return $fields;
			},
			$fields
		);
	}

	/**
	 * Applies editor changes to the country locales, so country specific
	 * defaults do not undo custom labels, requirements or the order.
	 *
	 * @param mixed $locales Locales by country.
	 * @return mixed
	 */
	public function locale( $locales ) {
		if ( ! is_array( $locales ) ) {
			return $locales;
		}
		return Classic::guard(
			function () use ( $locales ) {
				$changes = $this->core_changes();
				if ( empty( $changes ) ) {
					return $locales;
				}
				foreach ( $locales as $country => $fields ) {
					if ( ! is_array( $fields ) ) {
						continue;
					}
					foreach ( $changes as $name => $change ) {
						$current = isset( $fields[ $name ] ) && is_array( $fields[ $name ] ) ? $fields[ $name ] : array();
						if ( ! empty( $current['hidden'] ) && empty( $change['hidden'] ) ) {
							// The country does not use this field (for example the state in Poland).
							if ( isset( $change['priority'] ) ) {
								$current['priority'] = $change['priority'];
							}
						} else {
							$current = array_merge( $current, $change );
						}
						$locales[ $country ][ $name ] = $current;
					}
				}
				return $locales;
			},
			$locales
		);
	}

	/**
	 * Loads the enhancement script on the checkout page.
	 */
	public function assets(): void {
		if ( ! function_exists( 'is_checkout' ) || is_order_received_page() ) {
			return;
		}
		if ( is_checkout() || ( function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'checkout' ) > 0 && is_page( wc_get_page_id( 'checkout' ) ) ) ) {
			$this->enqueue();
		}
	}

	/**
	 * Loads the script whenever the checkout block is rendered, also outside the checkout page.
	 *
	 * @param mixed $content Block markup.
	 * @return mixed
	 */
	public function on_render( $content ) {
		$this->enqueue();
		return $content;
	}

	/**
	 * Enqueues the enhancement script and its data once.
	 */
	public function enqueue(): void {
		if ( ! $this->active() || empty( $this->registered ) || wp_script_is( 'bwcf-blocks', 'enqueued' ) ) {
			return;
		}
		$fields = array();
		foreach ( $this->registered as $key => $target ) {
			$field = $this->plugin->config()->field( $key );
			if ( null === $field ) {
				continue;
			}
			$fields[ $key ] = array(
				'id'    => $target[0],
				'loc'   => $target[1],
				'sect'  => $this->plugin->config()->section_of( $key ),
				'type'  => (string) $field['type'],
				'fee'   => Builder::has_fee( $field ),
				'types' => 'file' === $field['type'] ? (array) $field['file']['types'] : array(),
				'max'   => 'file' === $field['type'] ? size_format( (int) ( (float) $field['file']['max_mb'] * MB_IN_BYTES ) ) : '',
				'desc'  => wp_strip_all_tags( Labels::text( (string) $field['description'], $key . '.description' ) ),
				'opts'  => array(),
			);
			foreach ( Types::is_multi( (string) $field['type'] ) ? $field['options'] : array() as $option ) {
				$fields[ $key ]['opts'][] = array(
					'value' => (string) $option['value'],
					'label' => Labels::option( $field, $option ) . Builder::price_suffix( $field, (float) $option['price'] ),
				);
			}
		}
		wp_enqueue_style( 'bwcf-checkout', BWCF_URL . 'assets/front/checkout.css', array(), BWCF_VERSION );
		wp_enqueue_script( 'bwcf-blocks', BWCF_URL . 'assets/front/blocks.js', array( 'wp-data', 'wp-i18n' ), BWCF_VERSION, array( 'in_footer' => true ) );
		wp_set_script_translations( 'bwcf-blocks', 'beziworld-checkout-fields-for-woocommerce', BWCF_DIR . 'languages' );
		$data = array(
			'fields'  => $fields,
			'feeKeys' => $this->plugin->fees()->relevant_keys(),
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( Uploads::NONCE ),
		);
		wp_add_inline_script( 'bwcf-blocks', 'window.bwcfBlocks = ' . wp_json_encode( $data ) . ';', 'before' );
	}
}
