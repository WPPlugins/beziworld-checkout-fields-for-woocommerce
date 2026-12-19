<?php
/**
 * Field values on the thank you page and in My Account > Orders.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-checkout-fields-for-woocommerce/order/fields.php.
 *
 * @package Beziworld\CheckoutFields
 *
 * @var array $args {
 *     @type WC_Order $order   Order.
 *     @type array    $entries Entries: key, label, display, url.
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="woocommerce-additional-fields bwcf-order-details">
	<h2 class="woocommerce-column__title"><?php esc_html_e( 'Additional information', 'beziworld-checkout-fields-for-woocommerce' ); ?></h2>
	<table class="woocommerce-table shop_table bwcf-order-details__table">
		<tbody>
		<?php foreach ( (array) $args['entries'] as $bwcf_entry ) : ?>
			<tr>
				<th scope="row"><?php echo esc_html( (string) $bwcf_entry['label'] ); ?></th>
				<td>
					<?php if ( ! empty( $bwcf_entry['url'] ) ) : ?>
						<a href="<?php echo esc_url( (string) $bwcf_entry['url'] ); ?>"><?php echo esc_html( (string) $bwcf_entry['display'] ); ?></a>
					<?php else : ?>
						<?php echo nl2br( esc_html( (string) $bwcf_entry['display'] ) ); ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</section>
