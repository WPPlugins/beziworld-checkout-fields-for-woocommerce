<?php
/**
 * Custom section of the classic checkout.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-checkout-fields-for-woocommerce/checkout/section.php.
 *
 * @package Beziworld\CheckoutFields
 *
 * @var array $args {
 *     @type array  $section Section configuration.
 *     @type string $title   Translated title.
 *     @type array  $fields  WooCommerce form fields by key.
 *     @type array  $values  Values posted in the refreshed order review.
 * }
 */

defined( 'ABSPATH' ) || exit;

$bwcf_section = (array) $args['section'];
?>
<div class="bwcf-section woocommerce-additional-fields bwcf-section-<?php echo esc_attr( (string) $bwcf_section['id'] ); ?>">
	<?php if ( ! empty( $bwcf_section['show_title'] ) && '' !== (string) $args['title'] ) : ?>
		<h3><?php echo esc_html( (string) $args['title'] ); ?></h3>
	<?php endif; ?>
	<div class="woocommerce-additional-fields__field-wrapper">
		<?php
		foreach ( (array) $args['fields'] as $bwcf_key => $bwcf_field ) {
			$bwcf_value = array_key_exists( $bwcf_key, (array) $args['values'] ) ? $args['values'][ $bwcf_key ] : WC()->checkout()->get_value( (string) $bwcf_key );
			woocommerce_form_field( (string) $bwcf_key, (array) $bwcf_field, $bwcf_value );
		}
		?>
	</div>
</div>
