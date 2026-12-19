<?php
/**
 * Import and export tab.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-checkout-fields-for-woocommerce/admin/tabs/tools.php.
 *
 * @package Beziworld\CheckoutFields
 *
 * @var array $args {
 *     @type bool  $has_backup Whether a previous configuration exists.
 *     @type array $stats      Counts of the configuration.
 * }
 */

use Beziworld\CheckoutFields\Admin\AdminPage;
use Beziworld\CheckoutFields\Support\View;

defined( 'ABSPATH' ) || exit;

$bwcf_stats = (array) $args['stats'];
?>
<div class="bwcf-tools-grid">
	<section class="bw-card">
		<span class="bw-eyebrow"><?php esc_html_e( 'Export', 'beziworld-checkout-fields-for-woocommerce' ); ?></span>
		<h2 class="bw-card__title"><?php esc_html_e( 'Download the configuration', 'beziworld-checkout-fields-for-woocommerce' ); ?></h2>
		<p class="bw-card__lead">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: number of sections, 2: number of added fields, 3: fields with conditions, 4: fields with fees. */
					__( '%1$d sections, %2$d added fields, %3$d with conditions, %4$d with fees. The JSON file can be imported on another store, with WP-CLI (wp bwcf import) or through the REST API.', 'beziworld-checkout-fields-for-woocommerce' ),
					(int) $bwcf_stats['sections'],
					(int) $bwcf_stats['custom'],
					(int) $bwcf_stats['conditions'],
					(int) $bwcf_stats['fees']
				)
			);
			?>
		</p>
		<p><a class="bw-btn bw-btn--primary" href="<?php echo esc_url( AdminPage::action_url( 'export_config' ) ); ?>"><?php echo wp_kses( View::icon( 'download' ), View::svg_tags() ); ?><span><?php esc_html_e( 'Export JSON', 'beziworld-checkout-fields-for-woocommerce' ); ?></span></a></p>
	</section>

	<section class="bw-card">
		<span class="bw-eyebrow"><?php esc_html_e( 'Import', 'beziworld-checkout-fields-for-woocommerce' ); ?></span>
		<h2 class="bw-card__title"><?php esc_html_e( 'Load a configuration', 'beziworld-checkout-fields-for-woocommerce' ); ?></h2>
		<p class="bw-card__lead"><?php esc_html_e( 'The file is checked before it is saved; invalid parts are dropped and listed. The current configuration is kept as a backup you can restore.', 'beziworld-checkout-fields-for-woocommerce' ); ?></p>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bw-row">
			<?php wp_nonce_field( 'bwcf_import_config' ); ?>
			<input type="hidden" name="action" value="bwcf_import_config">
			<label class="bw-sr-only" for="bwcf-config-file"><?php esc_html_e( 'Configuration file', 'beziworld-checkout-fields-for-woocommerce' ); ?></label>
			<input type="file" id="bwcf-config-file" name="bwcf_config_file" accept=".json,application/json" required>
			<button type="submit" class="bw-btn"><?php echo wp_kses( View::icon( 'upload' ), View::svg_tags() ); ?><span><?php esc_html_e( 'Import', 'beziworld-checkout-fields-for-woocommerce' ); ?></span></button>
		</form>
	</section>

	<section class="bw-card">
		<span class="bw-eyebrow"><?php esc_html_e( 'Restore', 'beziworld-checkout-fields-for-woocommerce' ); ?></span>
		<h2 class="bw-card__title"><?php esc_html_e( 'Undo and defaults', 'beziworld-checkout-fields-for-woocommerce' ); ?></h2>
		<p class="bw-card__lead"><?php esc_html_e( 'Every save keeps the previous configuration. Restoring the defaults removes all changes and added fields; stored order values stay.', 'beziworld-checkout-fields-for-woocommerce' ); ?></p>
		<div class="bw-row">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'bwcf_undo_config' ); ?>
				<input type="hidden" name="action" value="bwcf_undo_config">
				<button type="submit" class="bw-btn"<?php disabled( empty( $args['has_backup'] ) ); ?>><?php echo wp_kses( View::icon( 'back' ), View::svg_tags() ); ?><span><?php esc_html_e( 'Restore the previous configuration', 'beziworld-checkout-fields-for-woocommerce' ); ?></span></button>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-bwcf-confirm="<?php esc_attr_e( 'Restore the WooCommerce default fields and remove all changes?', 'beziworld-checkout-fields-for-woocommerce' ); ?>">
				<?php wp_nonce_field( 'bwcf_reset_config' ); ?>
				<input type="hidden" name="action" value="bwcf_reset_config">
				<button type="submit" class="bw-btn bw-btn--danger"><?php echo wp_kses( View::icon( 'reset' ), View::svg_tags() ); ?><span><?php esc_html_e( 'Restore defaults', 'beziworld-checkout-fields-for-woocommerce' ); ?></span></button>
			</form>
		</div>
	</section>

	<section class="bw-card">
		<span class="bw-eyebrow"><?php esc_html_e( 'Developers', 'beziworld-checkout-fields-for-woocommerce' ); ?></span>
		<h2 class="bw-card__title"><?php esc_html_e( 'WP-CLI and REST API', 'beziworld-checkout-fields-for-woocommerce' ); ?></h2>
		<ul class="bwcf-code-list">
			<li><code>wp bwcf list</code></li>
			<li><code>wp bwcf export &gt; fields.json</code></li>
			<li><code>wp bwcf import fields.json</code></li>
			<li><code>wp bwcf validate fields.json</code></li>
			<li><code>wp bwcf order-fields 123 --format=json</code></li>
			<li><code>GET /wp-json/bwcf/v1/config</code></li>
			<li><code>PUT /wp-json/bwcf/v1/config</code></li>
			<li><code>GET /wp-json/wc/v3/orders/123</code>: <code>bwcf_fields</code></li>
		</ul>
	</section>
</div>
