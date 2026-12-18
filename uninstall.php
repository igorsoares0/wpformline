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

$formline_role = get_role( 'administrator' );
if ( $formline_role ) {
	$formline_role->remove_cap( 'formline_manage_forms' );
}
