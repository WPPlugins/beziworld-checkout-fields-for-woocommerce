<?php
/**
 * Admin screen footer.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-checkout-fields-for-woocommerce/admin/footer.php.
 *
 * @package Beziworld\CheckoutFields
 *
 * @var array $args Template variables; about holds the author links.
 */

defined( 'ABSPATH' ) || exit;
?>
	</div>
	<footer class="bw-footer">
		<span><?php esc_html_e( 'Beziworld - Checkout Fields for WooCommerce', 'beziworld-checkout-fields-for-woocommerce' ); ?></span>
		<a href="<?php echo esc_url( (string) $args['about']['product'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'beziworld-checkout-fields-for-woocommerce' ); ?></a>
		<a href="<?php echo esc_url( (string) $args['about']['support'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support', 'beziworld-checkout-fields-for-woocommerce' ); ?></a>
		<a href="<?php echo esc_url( (string) $args['about']['site'] ); ?>" target="_blank" rel="noopener noreferrer">beziworld.eu</a>
	</footer>
</div>
<noscript><p><?php esc_html_e( 'The field editor needs JavaScript.', 'beziworld-checkout-fields-for-woocommerce' ); ?></p></noscript>
</div>
