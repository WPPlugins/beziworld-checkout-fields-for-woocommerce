<?php
/**
 * Removes the plugin data when the owner opted in on the Settings tab.
 *
 * Values stored with orders are part of the order history and always stay.
 *
 * @package Beziworld\CheckoutFields
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$bwcf_settings = get_option( 'bwcf_settings', array() );
wp_clear_scheduled_hook( 'bwcf_cleanup_uploads' );
if ( ! is_array( $bwcf_settings ) || empty( $bwcf_settings['delete_data'] ) ) {
	return;
}

$bwcf_dir_name = (string) get_option( 'bwcf_storage_dir', '' );
if ( preg_match( '/^bwcf-private-[a-z0-9]{20}$/', $bwcf_dir_name ) ) {
	$bwcf_uploads = wp_upload_dir( null, false );
	$bwcf_dir     = trailingslashit( (string) $bwcf_uploads['basedir'] ) . $bwcf_dir_name;
	if ( is_dir( $bwcf_dir ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( WP_Filesystem() ) {
			global $wp_filesystem;
			$wp_filesystem->delete( $bwcf_dir, true );
		}
	}
}

foreach ( array( 'bwcf_config', 'bwcf_config_backup', 'bwcf_settings', 'bwcf_detected', 'bwcf_storage_dir', 'bwcf_storage_key', 'bwcf_version', 'bwcf_last_errors' ) as $bwcf_option ) {
	delete_option( $bwcf_option );
}
