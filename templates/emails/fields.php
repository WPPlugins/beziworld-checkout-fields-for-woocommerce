<?php
/**
 * Field values in HTML e-mails.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-checkout-fields-for-woocommerce/emails/fields.php.
 *
 * @package Beziworld\CheckoutFields
 *
 * @var array $args {
 *     @type WC_Order $order         Order.
 *     @type array    $entries       Entries: key, label, display, url.
 *     @type bool     $sent_to_admin Whether the e-mail goes to the store.
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bwcf-email-fields" style="margin-bottom: 24px;">
	<h2><?php esc_html_e( 'Additional information', 'beziworld-checkout-fields-for-woocommerce' ); ?></h2>
	<table class="td" cellspacing="0" cellpadding="6" border="1" style="width: 100%; border-collapse: collapse;">
		<tbody>
		<?php foreach ( (array) $args['entries'] as $bwcf_entry ) : ?>
			<tr>
				<th class="td" scope="row" style="text-align: left; width: 40%;"><?php echo esc_html( (string) $bwcf_entry['label'] ); ?></th>
				<td class="td" style="text-align: left;">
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
</div>
