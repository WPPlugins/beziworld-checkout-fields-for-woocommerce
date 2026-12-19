<?php
/**
 * Fields tab: the visual editor. The editor is rendered by assets/admin/app.js.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-checkout-fields-for-woocommerce/admin/tabs/fields.php.
 *
 * @package Beziworld\CheckoutFields
 *
 * @var array $args {
 *     @type string[] $problems Problems of the stored configuration.
 *     @type bool     $safe     Whether safe mode is on.
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( ! empty( $args['safe'] ) ) : ?>
	<div class="bw-notice bw-notice--warn" role="status"><div class="bw-notice__body"><p><?php esc_html_e( 'Safe mode is on: the checkout uses the WooCommerce core fields only. Your configuration is kept and can be edited; switch safe mode off on the Settings tab to apply it.', 'beziworld-checkout-fields-for-woocommerce' ); ?></p></div></div>
<?php endif; ?>
<?php foreach ( (array) $args['problems'] as $bwcf_problem ) : ?>
	<div class="bw-notice bw-notice--warn" role="status"><div class="bw-notice__body"><p><?php echo esc_html( (string) $bwcf_problem ); ?></p></div></div>
<?php endforeach; ?>
<div id="bwcf-editor" class="bwcf-editor">
	<section class="bw-card">
		<p class="bw-loading"><?php esc_html_e( 'Loading the field editor...', 'beziworld-checkout-fields-for-woocommerce' ); ?></p>
	</section>
</div>
