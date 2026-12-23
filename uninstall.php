<?php
/**
 * Removes PlotWeaver's settings, post data and audio files when the plugin is deleted.
 *
 * @package PlotWeaver
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'plotweaver_settings' );
delete_transient( 'plotweaver_languages' );
delete_post_meta_by_key( '_plotweaver_audio' );
delete_post_meta_by_key( '_plotweaver_mode' );
delete_post_meta_by_key( '_plotweaver_language' );
delete_post_meta_by_key( '_plotweaver_voice' );
wp_unschedule_hook( 'plotweaver_generate' );

global $wpdb;
// Voice lists are cached per language as transients.
$plotweaver_like = $wpdb->esc_like( '_transient_plotweaver_' ) . '%';
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $plotweaver_like, '_transient_timeout_plotweaver_%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

require_once ABSPATH . 'wp-admin/includes/file.php';
if ( WP_Filesystem() ) {
	global $wp_filesystem;
	$plotweaver_uploads = wp_upload_dir( null, false );
	$plotweaver_dir     = trailingslashit( $plotweaver_uploads['basedir'] ) . 'plotweaver';
	if ( $wp_filesystem->is_dir( $plotweaver_dir ) ) {
		$wp_filesystem->delete( $plotweaver_dir, true );
	}
}
