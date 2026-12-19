<?php
/**
 * "About the author" tab.
 *
 * A plain informational screen. It makes no external requests and unlocks
 * nothing; the bank details are shown only for voluntary support.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-checkout-fields-for-woocommerce/admin/tabs/about.php.
 *
 * @package Beziworld\CheckoutFields
 *
 * @var array $args Template variables; about holds the author details.
 */

defined( 'ABSPATH' ) || exit;

$bwcf_about = (array) $args['about'];
$bwcf_name  = __( 'Beziworld - Checkout Fields for WooCommerce', 'beziworld-checkout-fields-for-woocommerce' );
?>
<p class="bw-card__lead">
	<?php
	/* translators: %s: plugin name. */
	echo esc_html( sprintf( __( '%s is designed, built and maintained by Beziworld, a software studio from Poland.', 'beziworld-checkout-fields-for-woocommerce' ), $bwcf_name ) );
	?>
</p>
<div class="bwcf-about-grid">
	<section class="bw-card">
		<h2 class="bw-card__title"><?php esc_html_e( 'Author', 'beziworld-checkout-fields-for-woocommerce' ); ?></h2>
		<address class="bwcf-about-address">
			<strong><?php echo esc_html( (string) $bwcf_about['company'] ); ?></strong><br>
			<?php echo esc_html( (string) $bwcf_about['address'] ); ?><br>
			<?php echo esc_html( (string) $bwcf_about['ids'] ); ?><br>
			<a href="<?php echo esc_url( 'mailto:' . $bwcf_about['email'] ); ?>"><?php echo esc_html( (string) $bwcf_about['email'] ); ?></a>
		</address>
		<p class="bw-row">
			<a class="bw-btn" href="<?php echo esc_url( (string) $bwcf_about['site'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Visit beziworld.eu', 'beziworld-checkout-fields-for-woocommerce' ); ?></a>
			<a class="bw-btn" href="<?php echo esc_url( (string) $bwcf_about['product'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Plugin page', 'beziworld-checkout-fields-for-woocommerce' ); ?></a>
		</p>
	</section>
	<section class="bw-card">
		<h2 class="bw-card__title"><?php esc_html_e( 'Support the development', 'beziworld-checkout-fields-for-woocommerce' ); ?></h2>
		<p><?php esc_html_e( 'The plugin is free and stays free. If it saves you time, you can support its further development with a voluntary bank transfer. It is entirely optional and does not unlock any features.', 'beziworld-checkout-fields-for-woocommerce' ); ?></p>
		<dl class="bwcf-about-bank">
			<dt><?php esc_html_e( 'Recipient', 'beziworld-checkout-fields-for-woocommerce' ); ?></dt>
			<dd><?php echo esc_html( (string) $bwcf_about['recipient'] ); ?></dd>
			<dt><?php esc_html_e( 'Account number', 'beziworld-checkout-fields-for-woocommerce' ); ?></dt>
			<dd><code><?php echo esc_html( (string) $bwcf_about['account'] ); ?></code> <button type="button" class="bw-btn bw-btn--sm" data-copy="<?php echo esc_attr( str_replace( ' ', '', (string) $bwcf_about['account'] ) ); ?>" data-done="<?php esc_attr_e( 'Copied', 'beziworld-checkout-fields-for-woocommerce' ); ?>" hidden><?php esc_html_e( 'Copy', 'beziworld-checkout-fields-for-woocommerce' ); ?></button></dd>
			<dt><?php esc_html_e( 'IBAN / SWIFT (transfers from abroad)', 'beziworld-checkout-fields-for-woocommerce' ); ?></dt>
			<dd><code><?php echo esc_html( (string) $bwcf_about['iban'] ); ?></code> &middot; <code><?php echo esc_html( (string) $bwcf_about['swift'] ); ?></code></dd>
			<dt><?php esc_html_e( 'Transfer title', 'beziworld-checkout-fields-for-woocommerce' ); ?></dt>
			<dd>
				<?php
				/* translators: %s: plugin name. */
				echo esc_html( sprintf( __( 'Support for %s', 'beziworld-checkout-fields-for-woocommerce' ), $bwcf_name ) );
				?>
			</dd>
		</dl>
		<p class="bwcf-muted"><?php esc_html_e( 'Thank you. Every contribution goes into maintenance, compatibility updates and new features.', 'beziworld-checkout-fields-for-woocommerce' ); ?></p>
	</section>
</div>
