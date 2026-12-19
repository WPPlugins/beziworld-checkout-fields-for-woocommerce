<?php
/**
 * Diagnostics tab.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-checkout-fields-for-woocommerce/admin/tabs/diagnostics.php.
 *
 * @package Beziworld\CheckoutFields
 *
 * @var array $args {
 *     @type array $checks Rows: status, label, detail.
 * }
 */

defined( 'ABSPATH' ) || exit;

$bwcf_labels = array(
	'ok'     => __( 'OK', 'beziworld-checkout-fields-for-woocommerce' ),
	'info'   => __( 'Info', 'beziworld-checkout-fields-for-woocommerce' ),
	'warn'   => __( 'Check', 'beziworld-checkout-fields-for-woocommerce' ),
	'danger' => __( 'Problem', 'beziworld-checkout-fields-for-woocommerce' ),
);
?>
<section class="bw-card">
	<span class="bw-eyebrow"><?php esc_html_e( 'Diagnostics', 'beziworld-checkout-fields-for-woocommerce' ); ?></span>
	<h2 class="bw-card__title"><?php esc_html_e( 'Store and checkout', 'beziworld-checkout-fields-for-woocommerce' ); ?></h2>
	<p class="bw-card__lead"><?php esc_html_e( 'What the plugin found about this store, and the fields that behave differently in the checkout block.', 'beziworld-checkout-fields-for-woocommerce' ); ?></p>
	<div class="bw-table-wrap">
		<table class="bw-table">
			<tbody>
			<?php foreach ( (array) $args['checks'] as $bwcf_check ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( (string) $bwcf_check['label'] ); ?></th>
					<td><span class="bw-badge bw-badge--<?php echo esc_attr( (string) $bwcf_check['status'] ); ?>"><?php echo esc_html( $bwcf_labels[ $bwcf_check['status'] ] ?? (string) $bwcf_check['status'] ); ?></span></td>
					<td><?php echo esc_html( (string) $bwcf_check['detail'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</section>
