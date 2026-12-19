<?php
/**
 * Environment checks.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Admin;

use Beziworld\CheckoutFields\Checkout\Blocks;
use Beziworld\CheckoutFields\Checkout\Classic;
use Beziworld\CheckoutFields\Conditions\BlockRules;
use Beziworld\CheckoutFields\Conditions\Evaluator;
use Beziworld\CheckoutFields\Config\Settings;
use Beziworld\CheckoutFields\Fields\Labels;
use Beziworld\CheckoutFields\Fields\Types;
use Beziworld\CheckoutFields\Support\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Lists what the plugin found about the store, so problems can be solved
 * without guessing: which checkout is used, which features the installed
 * WooCommerce offers, and which fields behave differently in the block.
 */
class Diagnostics {

	/**
	 * All checks.
	 *
	 * @return array<int, array{status: string, label: string, detail: string}>
	 */
	public static function checks(): array {
		$checks   = array();
		$wc       = defined( 'WC_VERSION' ) ? (string) WC_VERSION : '';
		$checks[] = self::row( version_compare( $wc, '8.9', '>=' ) ? 'ok' : 'warn', __( 'WooCommerce version', 'beziworld-checkout-fields-for-woocommerce' ), $wc );

		$block    = Blocks::checkout_uses_block();
		$checks[] = self::row( 'info', __( 'Checkout page', 'beziworld-checkout-fields-for-woocommerce' ), $block ? __( 'Checkout block', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Classic checkout (shortcode)', 'beziworld-checkout-fields-for-woocommerce' ) );

		$api      = function_exists( 'woocommerce_register_additional_checkout_field' );
		$checks[] = self::row( $api ? 'ok' : 'warn', __( 'Additional Checkout Fields API', 'beziworld-checkout-fields-for-woocommerce' ), $api ? __( 'Available', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Not available; the checkout block shows only the core fields.', 'beziworld-checkout-fields-for-woocommerce' ) );

		$rules    = BlockRules::supported();
		$checks[] = self::row( $rules ? 'ok' : 'warn', __( 'Live conditions in the checkout block', 'beziworld-checkout-fields-for-woocommerce' ), $rules ? __( 'Supported (JSON schema rules)', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Not supported by this WooCommerce version; conditions are applied when the order is placed.', 'beziworld-checkout-fields-for-woocommerce' ) );

		$active   = bwcf()->blocks()->active();
		$checks[] = self::row( $block && ! $active ? 'warn' : 'info', __( 'Fields registered in the checkout block', 'beziworld-checkout-fields-for-woocommerce' ), $active ? __( 'Yes', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'No', 'beziworld-checkout-fields-for-woocommerce' ) );

		$hpos     = class_exists( 'Automattic\\WooCommerce\\Utilities\\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		$checks[] = self::row( 'ok', __( 'Order storage', 'beziworld-checkout-fields-for-woocommerce' ), $hpos ? __( 'High-performance order storage (HPOS)', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'WordPress posts storage', 'beziworld-checkout-fields-for-woocommerce' ) );

		$safe     = Classic::off();
		$checks[] = self::row( $safe ? 'warn' : 'ok', __( 'Safe mode', 'beziworld-checkout-fields-for-woocommerce' ), $safe ? __( 'On: the checkout uses the WooCommerce core fields only.', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Off', 'beziworld-checkout-fields-for-woocommerce' ) );

		$problems = bwcf()->config()->problems();
		$checks[] = self::row( empty( $problems ) ? 'ok' : 'warn', __( 'Stored configuration', 'beziworld-checkout-fields-for-woocommerce' ), empty( $problems ) ? __( 'Valid', 'beziworld-checkout-fields-for-woocommerce' ) : implode( ' ', $problems ) );

		$base     = bwcf()->uploads()->base();
		$checks[] = self::row( '' !== $base && wp_is_writable( $base ) ? 'ok' : 'danger', __( 'Private file storage', 'beziworld-checkout-fields-for-woocommerce' ), '' !== $base ? __( 'Writable, files encrypted at rest under random names and protected with deny rules', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'The uploads directory is not writable; file fields cannot accept files.', 'beziworld-checkout-fields-for-woocommerce' ) );

		$finfo    = function_exists( 'finfo_open' );
		$checks[] = self::row( $finfo ? 'ok' : 'warn', __( 'File type detection from content', 'beziworld-checkout-fields-for-woocommerce' ), $finfo ? 'fileinfo' : __( 'The PHP fileinfo extension is missing; ask the host to enable it.', 'beziworld-checkout-fields-for-woocommerce' ) );

		$zip      = class_exists( 'ZipArchive' );
		$checks[] = self::row( $zip ? 'ok' : 'warn', __( 'Archive inspection', 'beziworld-checkout-fields-for-woocommerce' ), $zip ? 'zip' : __( 'The PHP zip extension is missing, so ZIP and office files cannot be inspected and are rejected.', 'beziworld-checkout-fields-for-woocommerce' ) );

		$max      = wp_max_upload_size();
		$checks[] = self::row( 'info', __( 'Largest upload the server accepts', 'beziworld-checkout-fields-for-woocommerce' ), size_format( $max ) );

		$checks[] = self::row( 'info', __( 'Scheduled clean-up of temporary uploads', 'beziworld-checkout-fields-for-woocommerce' ), wp_next_scheduled( \Beziworld\CheckoutFields\Files\Uploads::CRON ) ? __( 'Scheduled', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'Not scheduled', 'beziworld-checkout-fields-for-woocommerce' ) );

		foreach ( self::other_plugins() as $name ) {
			/* translators: %s: plugin name. */
			$checks[] = self::row( 'warn', __( 'Other checkout field plugin', 'beziworld-checkout-fields-for-woocommerce' ), sprintf( __( '%s is active. Two field editors changing the same fields can conflict; keep only one.', 'beziworld-checkout-fields-for-woocommerce' ), $name ) );
		}
		if ( defined( 'BWGR_VERSION' ) || class_exists( 'Beziworld\\GusRegon\\Plugin' ) ) {
			$checks[] = self::row( 'ok', __( 'Beziworld GUS REGON', 'beziworld-checkout-fields-for-woocommerce' ), __( 'Active. Its NIP field is detected as a field of another plugin and is never removed; you can move it in the editor.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}

		foreach ( self::block_gaps() as $gap ) {
			$checks[] = self::row( 'info', __( 'Checkout block difference', 'beziworld-checkout-fields-for-woocommerce' ), $gap );
		}
		foreach ( Log::recent() as $entry ) {
			$checks[] = self::row( 'warn', __( 'Recent error', 'beziworld-checkout-fields-for-woocommerce' ), wp_date( 'Y-m-d H:i', (int) $entry['time'] ) . ': ' . $entry['message'] );
		}

		/**
		 * Filters the rows of the Diagnostics tab.
		 *
		 * @param array<int, array{status: string, label: string, detail: string}> $checks Rows.
		 */
		return (array) apply_filters( 'bwcf/diagnostics', $checks );
	}

	/**
	 * One row.
	 *
	 * @param string $status ok, info, warn or danger.
	 * @param string $label  Label.
	 * @param string $detail Detail.
	 * @return array{status: string, label: string, detail: string}
	 */
	private static function row( string $status, string $label, string $detail ): array {
		return array(
			'status' => $status,
			'label'  => $label,
			'detail' => $detail,
		);
	}

	/**
	 * Other active checkout field editors.
	 *
	 * @return string[]
	 */
	private static function other_plugins(): array {
		$known  = array(
			'flexible-checkout-fields/flexible-checkout-fields.php' => 'Flexible Checkout Fields',
			'flexible-checkout-fields-pro/flexible-checkout-fields-pro.php' => 'Flexible Checkout Fields PRO',
			'woo-checkout-field-editor-pro/checkout-form-designer.php' => 'Checkout Field Editor (ThemeHigh)',
			'woocommerce-checkout-manager/woocommerce-checkout-manager.php' => 'Checkout Field Manager (QuadLayers)',
			'woocommerce-checkout-field-editor/woocommerce-checkout-field-editor.php' => 'Checkout Field Editor (WooCommerce)',
		);
		$active = (array) get_option( 'active_plugins', array() );
		$out    = array();
		foreach ( $known as $file => $name ) {
			if ( in_array( $file, $active, true ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Configured fields that work differently in the checkout block.
	 *
	 * @return string[]
	 */
	public static function block_gaps(): array {
		$gaps = array();
		foreach ( bwcf()->config()->get()['sections'] as $sid => $section ) {
			foreach ( $section['fields'] as $field ) {
				if ( empty( $field['enabled'] ) ) {
					continue;
				}
				$label = wp_strip_all_tags( Labels::label( $field ) );
				$label = '' !== $label ? $label : (string) $field['key'];
				if ( 'custom' !== $field['origin'] ) {
					if ( Evaluator::has_rules( $field ) ) {
						/* translators: %s: field label. */
						$gaps[] = sprintf( __( '%s: conditions of WooCommerce core fields apply in the classic checkout only.', 'beziworld-checkout-fields-for-woocommerce' ), $label );
					}
					continue;
				}
				$def = Types::get( (string) $field['type'] );
				if ( null !== $def && '' === (string) $def['block'] && 'hidden' !== $field['type'] ) {
					/* translators: %s: field label. */
					$gaps[] = sprintf( __( '%s: headings and information texts are shown in the classic checkout only.', 'beziworld-checkout-fields-for-woocommerce' ), $label );
				}
				if ( 'radio' === $field['type'] ) {
					/* translators: %s: field label. */
					$gaps[] = sprintf( __( '%s: radio buttons are shown as a select list in the checkout block.', 'beziworld-checkout-fields-for-woocommerce' ), $label );
				}
				if ( 'textarea' === $field['type'] ) {
					/* translators: %s: field label. */
					$gaps[] = sprintf( __( '%s: paragraph text is a single line input in the checkout block.', 'beziworld-checkout-fields-for-woocommerce' ), $label );
				}
				if ( in_array( $sid, array( 'billing', 'shipping' ), true ) && 'auto' === $field['block']['location'] ) {
					/* translators: %s: field label. */
					$gaps[] = sprintf( __( '%s: in the checkout block, address fields appear in both the billing and the shipping address form.', 'beziworld-checkout-fields-for-woocommerce' ), $label );
				}
				if ( Evaluator::has_rules( $field ) && BlockRules::supported() ) {
					$ids = bwcf()->blocks()->registered();
					if ( null === ( new BlockRules( bwcf()->config(), $ids ) )->options( $field ) ) {
						/* translators: %s: field label. */
						$gaps[] = sprintf( __( '%s: these conditions cannot be shown live in the checkout block; they are applied when the order is placed.', 'beziworld-checkout-fields-for-woocommerce' ), $label );
					}
				}
			}
		}
		if ( ! empty( Settings::get( 'safe_mode' ) ) ) {
			$gaps = array();
		}
		return $gaps;
	}
}
