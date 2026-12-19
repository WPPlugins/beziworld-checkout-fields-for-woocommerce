<?php
/**
 * Admin screen header: kit root, brand, theme toggle, tabs and notices.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-checkout-fields-for-woocommerce/admin/header.php.
 *
 * @package Beziworld\CheckoutFields
 *
 * @var array $args {
 *     @type string     $tab     Current tab.
 *     @type array      $tabs    Tabs: id => label, template.
 *     @type array|null $notice  Notice: type, message.
 *     @type string     $version Plugin version.
 * }
 */

use Beziworld\CheckoutFields\Admin\AdminPage;
use Beziworld\CheckoutFields\Support\View;

defined( 'ABSPATH' ) || exit;

$bwcf_notice = $args['notice'];
?>
<div class="wrap bwcf-wrap">
<div class="bw-ui bw-ui--wp bwcf" data-bw-theme="dark" data-bw-theme-key="bwcf-theme">
<?php
wp_print_inline_script_tag( '(function(r){try{var t=window.localStorage.getItem("bwcf-theme");if(t==="dark"||t==="light"||t==="auto"){r.setAttribute("data-bw-theme",t);}}catch(e){}}(document.currentScript.parentNode));' );
?>
	<header class="bw-header">
		<div class="bw-header__brand">
			<?php echo wp_kses( View::logo(), View::svg_tags() ); ?>
			<div>
				<p class="bw-header__title"><?php esc_html_e( 'Checkout Fields', 'beziworld-checkout-fields-for-woocommerce' ); ?></p>
				<div class="bw-header__meta"><span class="bw-badge bw-badge--info">v<?php echo esc_html( (string) $args['version'] ); ?></span></div>
			</div>
		</div>
		<div class="bw-header__actions">
			<?php
			printf(
				'<button type="button" class="bw-btn bw-btn--sm bw-btn--tool bw-theme-toggle" data-label="%1$s" data-label-dark="%2$s" data-label-light="%3$s" data-label-auto="%4$s" aria-label="%5$s" title="%5$s"><svg class="bw-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M12 3a9 9 0 1 0 0 18a9 9 0 1 0 0-18z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M12 3v18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="bw-btn__label">%5$s</span></button>',
				/* translators: %s: theme name (Dark, Light or Auto). */
				esc_attr__( 'Theme: %s', 'beziworld-checkout-fields-for-woocommerce' ),
				esc_attr__( 'Dark', 'beziworld-checkout-fields-for-woocommerce' ),
				esc_attr__( 'Light', 'beziworld-checkout-fields-for-woocommerce' ),
				esc_attr__( 'Auto', 'beziworld-checkout-fields-for-woocommerce' ),
				/* translators: %s: theme name (Dark, Light or Auto). */
				esc_attr( sprintf( __( 'Theme: %s', 'beziworld-checkout-fields-for-woocommerce' ), __( 'Dark', 'beziworld-checkout-fields-for-woocommerce' ) ) )
			);
			?>
		</div>
	</header>

	<nav class="bw-tabs" aria-label="<?php esc_attr_e( 'Checkout Fields sections', 'beziworld-checkout-fields-for-woocommerce' ); ?>">
		<?php foreach ( $args['tabs'] as $bwcf_id => $bwcf_tab ) : ?>
			<?php
			if ( ! empty( $bwcf_tab['hidden'] ) ) {
				continue;
			}
			?>
			<a class="bw-tab" href="<?php echo esc_url( AdminPage::url( (string) $bwcf_id ) ); ?>"<?php echo $bwcf_id === $args['tab'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( (string) $bwcf_tab['label'] ); ?></a>
		<?php endforeach; ?>
	</nav>

	<h1 class="bw-sr-only"><?php echo esc_html( (string) ( $args['tabs'][ $args['tab'] ]['label'] ?? '' ) ); ?></h1>
	<hr class="wp-header-end">
	<?php if ( is_array( $bwcf_notice ) ) : ?>
		<div class="bw-notice bw-notice--<?php echo esc_attr( (string) $bwcf_notice['type'] ); ?>" role="<?php echo 'error' === $bwcf_notice['type'] ? 'alert' : 'status'; ?>">
			<div class="bw-notice__body"><p><?php echo esc_html( (string) $bwcf_notice['message'] ); ?></p></div>
		</div>
	<?php endif; ?>
	<div class="bw-body bwcf-body bwcf-tab-<?php echo esc_attr( (string) $args['tab'] ); ?>">
