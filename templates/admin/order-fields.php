<?php
/**
 * Meta box "Checkout fields" on the order screen.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-checkout-fields-for-woocommerce/admin/order-fields.php.
 *
 * @package Beziworld\CheckoutFields
 *
 * @var array $args {
 *     @type array  $fields Fields by key.
 *     @type array  $values Stored values by key.
 *     @type array  $files  File data by key (name, size, url) or null.
 *     @type string $nonce  Nonce action.
 * }
 */

use Beziworld\CheckoutFields\Fields\Labels;
use Beziworld\CheckoutFields\Fields\Values;

defined( 'ABSPATH' ) || exit;

wp_nonce_field( (string) $args['nonce'], 'bwcf_order_fields_nonce' );
?>
<div class="bwcf-order-fields">
	<?php if ( empty( $args['fields'] ) ) : ?>
		<p><?php esc_html_e( 'No additional fields are configured.', 'beziworld-checkout-fields-for-woocommerce' ); ?></p>
	<?php endif; ?>
	<?php foreach ( (array) $args['fields'] as $bwcf_key => $bwcf_field ) : ?>
		<?php
		$bwcf_value = (string) ( $args['values'][ $bwcf_key ] ?? '' );
		$bwcf_id    = 'bwcf-order-' . $bwcf_key;
		$bwcf_label = wp_strip_all_tags( Labels::label( $bwcf_field ) );
		$bwcf_name  = 'bwcf_order[' . $bwcf_key . ']';
		?>
		<p class="form-field form-field-wide">
			<label for="<?php echo esc_attr( $bwcf_id ); ?>"><?php echo esc_html( '' !== $bwcf_label ? $bwcf_label : (string) $bwcf_key ); ?></label>
			<?php if ( 'file' === $bwcf_field['type'] ) : ?>
				<?php $bwcf_file = $args['files'][ $bwcf_key ] ?? null; ?>
				<?php if ( is_array( $bwcf_file ) ) : ?>
					<a id="<?php echo esc_attr( $bwcf_id ); ?>" href="<?php echo esc_url( (string) $bwcf_file['url'] ); ?>"><?php echo esc_html( (string) $bwcf_file['name'] ); ?></a> (<?php echo esc_html( (string) $bwcf_file['size'] ); ?>)
					<label class="bwcf-remove"><input type="checkbox" name="bwcf_remove_file[]" value="<?php echo esc_attr( (string) $bwcf_key ); ?>"> <?php esc_html_e( 'Delete the file', 'beziworld-checkout-fields-for-woocommerce' ); ?></label>
				<?php else : ?>
					<span id="<?php echo esc_attr( $bwcf_id ); ?>"><?php esc_html_e( 'No file', 'beziworld-checkout-fields-for-woocommerce' ); ?></span>
				<?php endif; ?>
			<?php elseif ( in_array( $bwcf_field['type'], array( 'select', 'radio' ), true ) ) : ?>
				<select id="<?php echo esc_attr( $bwcf_id ); ?>" name="<?php echo esc_attr( $bwcf_name ); ?>">
					<option value=""></option>
					<?php foreach ( (array) $bwcf_field['options'] as $bwcf_option ) : ?>
						<option value="<?php echo esc_attr( (string) $bwcf_option['value'] ); ?>"<?php selected( $bwcf_value, (string) $bwcf_option['value'] ); ?>><?php echo esc_html( Labels::option( $bwcf_field, $bwcf_option ) ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php elseif ( in_array( $bwcf_field['type'], array( 'checkbox', 'consent' ), true ) ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $bwcf_name ); ?>" value="">
				<input type="checkbox" id="<?php echo esc_attr( $bwcf_id ); ?>" name="<?php echo esc_attr( $bwcf_name ); ?>" value="1"<?php checked( '1', $bwcf_value ); ?>>
			<?php elseif ( 'textarea' === $bwcf_field['type'] ) : ?>
				<textarea id="<?php echo esc_attr( $bwcf_id ); ?>" name="<?php echo esc_attr( $bwcf_name ); ?>" rows="3"><?php echo esc_textarea( $bwcf_value ); ?></textarea>
			<?php else : ?>
				<input type="text" id="<?php echo esc_attr( $bwcf_id ); ?>" name="<?php echo esc_attr( $bwcf_name ); ?>" value="<?php echo esc_attr( $bwcf_value ); ?>">
				<?php if ( ! empty( $bwcf_field['options'] ) && '' !== $bwcf_value ) : ?>
					<span class="description"><?php echo esc_html( Values::display( $bwcf_field, $bwcf_value ) ); ?></span>
				<?php endif; ?>
			<?php endif; ?>
		</p>
	<?php endforeach; ?>
</div>
