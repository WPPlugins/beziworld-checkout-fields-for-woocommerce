<?php
/**
 * Settings tab.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-checkout-fields-for-woocommerce/admin/tabs/settings.php.
 *
 * @package Beziworld\CheckoutFields
 *
 * @var array $args {
 *     @type array $settings    Settings.
 *     @type array $tax_classes Tax class slug => name.
 * }
 */

use Beziworld\CheckoutFields\Support\View;

defined( 'ABSPATH' ) || exit;

$bwcf_s = (array) $args['settings'];
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bwcf-settings">
	<?php wp_nonce_field( 'bwcf_save_settings' ); ?>
	<input type="hidden" name="action" value="bwcf_save_settings">

	<section class="bw-card">
		<span class="bw-eyebrow"><?php esc_html_e( 'Checkout', 'beziworld-checkout-fields-for-woocommerce' ); ?></span>
		<h2 class="bw-card__title"><?php esc_html_e( 'Classic and block checkout', 'beziworld-checkout-fields-for-woocommerce' ); ?></h2>
		<p class="bw-card__lead"><?php esc_html_e( 'The classic checkout always uses the configuration. For the checkout block, the fields are registered with the WooCommerce Additional Checkout Fields API.', 'beziworld-checkout-fields-for-woocommerce' ); ?></p>
		<div class="bw-fields">
			<?php
			View::select(
				'settings[block_mode]',
				array(
					'auto'   => __( 'Automatic: when the checkout page contains the checkout block', 'beziworld-checkout-fields-for-woocommerce' ),
					'always' => __( 'Always register the fields in the checkout block', 'beziworld-checkout-fields-for-woocommerce' ),
					'never'  => __( 'Never (classic checkout only)', 'beziworld-checkout-fields-for-woocommerce' ),
				),
				(string) $bwcf_s['block_mode'],
				__( 'Checkout block fields', 'beziworld-checkout-fields-for-woocommerce' ),
				__( 'With the checkout block, WooCommerce also shows the address fields in My Account.', 'beziworld-checkout-fields-for-woocommerce' ),
				array( 'wrap' => 'bw-field--wide' )
			);
			?>
		</div>
		<div class="bw-checklist bwcf-gap">
			<?php
			View::toggle( 'settings[live_validation]', $bwcf_s['live_validation'], __( 'Check values while the customer types (classic checkout)', 'beziworld-checkout-fields-for-woocommerce' ) );
			View::toggle( 'settings[safe_mode]', $bwcf_s['safe_mode'], __( 'Safe mode: ignore the configuration and use the WooCommerce core fields', 'beziworld-checkout-fields-for-woocommerce' ) );
			?>
		</div>
	</section>

	<section class="bw-card">
		<span class="bw-eyebrow"><?php esc_html_e( 'Files', 'beziworld-checkout-fields-for-woocommerce' ); ?></span>
		<h2 class="bw-card__title"><?php esc_html_e( 'Uploaded files', 'beziworld-checkout-fields-for-woocommerce' ); ?></h2>
		<p class="bw-card__lead"><?php esc_html_e( 'Files are stored in a private directory and are available only through signed links that expire. The type of every file is checked from its content.', 'beziworld-checkout-fields-for-woocommerce' ); ?></p>
		<div class="bw-fields">
			<?php
			View::input( 'settings[link_days]', (string) $bwcf_s['link_days'], __( 'Validity of download links in e-mails (days)', 'beziworld-checkout-fields-for-woocommerce' ), '', array( 'type' => 'number', 'min' => '1', 'max' => '365' ) );
			View::input( 'settings[temp_hours]', (string) $bwcf_s['temp_hours'], __( 'Keep files of unfinished orders (hours)', 'beziworld-checkout-fields-for-woocommerce' ), '', array( 'type' => 'number', 'min' => '1', 'max' => '168' ) );
			?>
		</div>
		<div class="bw-checklist bwcf-gap">
			<?php View::toggle( 'settings[admin_file_mail]', $bwcf_s['admin_file_mail'], __( 'Add download links to the e-mails for the store', 'beziworld-checkout-fields-for-woocommerce' ) ); ?>
		</div>
	</section>

	<section class="bw-card">
		<span class="bw-eyebrow"><?php esc_html_e( 'Fees and orders', 'beziworld-checkout-fields-for-woocommerce' ); ?></span>
		<h2 class="bw-card__title"><?php esc_html_e( 'Field fees and the order list', 'beziworld-checkout-fields-for-woocommerce' ); ?></h2>
		<div class="bw-fields">
			<?php View::select( 'settings[fee_tax_class]', (array) $args['tax_classes'], (string) $bwcf_s['fee_tax_class'], __( 'Tax class of taxable field fees', 'beziworld-checkout-fields-for-woocommerce' ) ); ?>
		</div>
		<div class="bw-checklist bwcf-gap">
			<?php View::toggle( 'settings[order_column]', $bwcf_s['order_column'], __( 'Show a "Checkout fields" column in the order list', 'beziworld-checkout-fields-for-woocommerce' ) ); ?>
		</div>
	</section>

	<section class="bw-card">
		<span class="bw-eyebrow"><?php esc_html_e( 'Data', 'beziworld-checkout-fields-for-woocommerce' ); ?></span>
		<h2 class="bw-card__title"><?php esc_html_e( 'Uninstall', 'beziworld-checkout-fields-for-woocommerce' ); ?></h2>
		<p class="bw-card__lead"><?php esc_html_e( 'Values stored with orders always stay with the orders. When this option is on, deleting the plugin also removes its configuration, settings and the private uploads directory.', 'beziworld-checkout-fields-for-woocommerce' ); ?></p>
		<div class="bw-checklist">
			<?php View::toggle( 'settings[delete_data]', $bwcf_s['delete_data'], __( 'Remove the configuration and uploaded files when the plugin is deleted', 'beziworld-checkout-fields-for-woocommerce' ) ); ?>
		</div>
	</section>

	<div class="bw-savebar">
		<span class="bw-savebar__status"></span>
		<button type="submit" class="bw-btn bw-btn--primary"><?php esc_html_e( 'Save settings', 'beziworld-checkout-fields-for-woocommerce' ); ?></button>
	</div>
</form>
