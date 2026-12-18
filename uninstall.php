<?php
/**
 * Uninstall: removes all plugin data only when the site opted in (Settings › Advanced).
 *
 * @package Formline
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$formline_settings = get_option( 'formline_settings', array() );
if ( empty( $formline_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

// Entries.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}formline_entry_values" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}formline_entries" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange

// Forms (and their revisions).
$formline_form_ids = get_posts(
	array(
		'post_type'      => 'formline_form',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $formline_form_ids as $formline_form_id ) {
	wp_delete_post( $formline_form_id, true );
}

// Options, transients, cron and capability.
delete_option( 'formline_settings' );
delete_option( 'formline_db_version' );
delete_option( 'formline_flush_rewrite' );
// Rate-limit buckets (`formline_rl_*`, see Antispam::is_rate_limited()).
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_formline\\_rl\\_%' OR option_name LIKE '\\_transient\\_timeout\\_formline\\_rl\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
wp_clear_scheduled_hook( 'formline_retention_cleanup' );

// Pro data. Written without Pro's classes: the data can outlive a switch back to the free build.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}formline_entry_meta" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
delete_option( 'formline_pro_settings' ); // Holds the Stripe and integration secrets.
delete_option( 'formline_pro_db_version' );
// Cached Google access tokens (`formline_gtoken_*`).
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_formline\\_gtoken\\_%' OR option_name LIKE '\\_transient\\_timeout\\_formline\\_gtoken\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
// Integration retries carry arguments, so clear every instance of the hook.
wp_unschedule_hook( 'formline_retry_integration' );

// Uploaded files, only inside the uploads folder. Links are removed, never followed.
$formline_uploads_base = wp_upload_dir( null, false )['basedir'];
$formline_real_base    = realpath( $formline_uploads_base );
$formline_real_dir     = realpath( $formline_uploads_base . '/formline-uploads' );
if (
	$formline_real_base && $formline_real_dir && is_dir( $formline_real_dir ) && ! is_link( $formline_uploads_base . '/formline-uploads' )
	&& 0 === strpos( wp_normalize_path( $formline_real_dir ), trailingslashit( wp_normalize_path( $formline_real_base ) ) )
) {
	$formline_items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $formline_real_dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $formline_items as $formline_item ) {
		if ( $formline_item->isDir() && ! $formline_item->isLink() ) {
			rmdir( $formline_item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		} else {
			unlink( $formline_item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
	}
	rmdir( $formline_real_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}

$formline_role = get_role( 'administrator' );
if ( $formline_role ) {
	$formline_role->remove_cap( 'formline_manage_forms' );
}
