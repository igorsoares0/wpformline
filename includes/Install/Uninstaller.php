<?php
/**
 * Removes all plugin data on uninstall, only when the site opted in (Settings › Advanced).
 *
 * @package Formline
 */

namespace Formline\Install;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

defined( 'ABSPATH' ) || exit;

/**
 * Runs from Freemius' `after_uninstall` hook (Freemius owns the plugin's uninstall hook, so there is
 * no uninstall.php), or from WordPress' uninstall hook when the SDK is off in local development.
 */
final class Uninstaller {

	/**
	 * Deletes forms, entries, settings and files if the site asked for it.
	 *
	 * @return void
	 */
	public static function run() {
		$settings = get_option( 'formline_settings', array() );
		if ( empty( $settings['delete_data_on_uninstall'] ) ) {
			return;
		}

		global $wpdb;

		// Entries.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}formline_entry_values" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}formline_entries" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange

		// Forms (and their revisions).
		$form_ids = get_posts(
			array(
				'post_type'      => 'formline_form',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $form_ids as $form_id ) {
			wp_delete_post( $form_id, true );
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
		$uploads_base = wp_upload_dir( null, false )['basedir'];
		$real_base    = realpath( $uploads_base );
		$real_dir     = realpath( $uploads_base . '/formline-uploads' );
		if (
			$real_base && $real_dir && is_dir( $real_dir ) && ! is_link( $uploads_base . '/formline-uploads' )
			&& 0 === strpos( wp_normalize_path( $real_dir ), trailingslashit( wp_normalize_path( $real_base ) ) )
		) {
			$items = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $real_dir, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $items as $item ) {
				if ( $item->isDir() && ! $item->isLink() ) {
					rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
				} else {
					unlink( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				}
			}
			rmdir( $real_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}

		$role = get_role( 'administrator' );
		if ( $role ) {
			$role->remove_cap( 'formline_manage_forms' );
		}
	}
}
