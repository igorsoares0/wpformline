<?php
/**
 * Personal data export/erase (Tools › Export/Erase Personal Data) and retention clean-up.
 *
 * @package Formline
 */

namespace Formline\Privacy;

use Formline\Entries\Repository;
use Formline\Forms\PostType;
use Formline\Plugin;
use Formline\Schema\Schema;
use Formline\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Finds a person's entries by email address: any stored value equal to it.
 */
final class Privacy {

	const CRON_HOOK = 'formline_retention_cleanup';
	const PAGE_SIZE = 50;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'add_eraser' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'cleanup' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_policy_text' ) );

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Registers the exporter.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public static function add_exporter( $exporters ) {
		$exporters['formline'] = array(
			'exporter_friendly_name' => __( 'Form entries', 'formline' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Registers the eraser.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public static function add_eraser( $erasers ) {
		$erasers['formline'] = array(
			'eraser_friendly_name' => __( 'Form entries', 'formline' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exporter callback.
	 *
	 * @param string $email Email address.
	 * @param int    $page  1-based page.
	 * @return array{data: array<int, mixed>, done: bool}
	 */
	public static function export( $email, $page = 1 ) {
		$repo = new Repository();
		$ids  = $repo->ids_by_email( (string) $email, self::PAGE_SIZE, (int) $page );
		$data = array();

		foreach ( $ids as $id ) {
			$entry = $repo->find( $id );
			if ( ! $entry ) {
				continue;
			}
			$schema = Schema::load( (int) $entry['form_id'] );
			$items  = array(
				array(
					'name'  => __( 'Form', 'formline' ),
					'value' => $schema ? get_the_title( $schema->form_id() ) : '#' . $entry['form_id'],
				),
				array(
					'name'  => __( 'Submitted', 'formline' ),
					'value' => get_date_from_gmt( $entry['created_at'] ),
				),
				array(
					'name'  => __( 'Page', 'formline' ),
					'value' => $entry['source_url'],
				),
			);
			foreach ( $entry['values'] as $field_id => $value ) {
				$field   = $schema ? $schema->field_by_id( $field_id ) : null;
				$type    = $field ? Plugin::instance()->fields()->get( $field['type'] ) : null;
				$items[] = array(
					'name'  => $field && '' !== $field['label'] ? $field['label'] : $field_id,
					'value' => $type ? $type->format_value( $value, $field ) : ( is_array( $value ) ? implode( ', ', $value ) : (string) $value ),
				);
			}
			$data[] = array(
				'group_id'    => 'formline-entries',
				'group_label' => __( 'Form entries', 'formline' ),
				'item_id'     => 'formline-entry-' . $id,
				'data'        => $items,
			);
		}

		return array(
			'data' => $data,
			'done' => count( $ids ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Eraser callback: deletes the person's entries.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (always 1: deleted rows no longer match).
	 * @return array{items_removed: int, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ) {
		unset( $page );
		$repo    = new Repository();
		$ids     = $repo->ids_by_email( (string) $email, self::PAGE_SIZE, 1 );
		$removed = $repo->delete( $ids );

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $ids ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Deletes entries older than each form's retention period. Runs daily.
	 *
	 * @return int Entries deleted.
	 */
	public static function cleanup() {
		$repo    = new Repository();
		$deleted = 0;
		$forms   = get_posts(
			array(
				'post_type'      => PostType::NAME,
				'post_status'    => array( 'publish', 'draft', 'trash' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		foreach ( $forms as $form_id ) {
			$days = self::retention_days( (int) $form_id );
			if ( $days <= 0 ) {
				continue;
			}
			$before = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
			do {
				$ids      = $repo->ids_older_than( (int) $form_id, $before, 500 );
				$deleted += $repo->delete( $ids );
				$batch    = count( $ids );
			} while ( 500 === $batch );
		}
		return $deleted;
	}

	/**
	 * Retention for a form: its own setting, else the global one. 0 keeps entries forever.
	 *
	 * @param int $form_id Form ID.
	 * @return int Days.
	 */
	public static function retention_days( $form_id ) {
		$post = get_post( $form_id );
		if ( ! $post ) {
			return 0;
		}
		$schema = new Schema( Schema::decode( $post->post_content ), $form_id );
		return (int) $schema->setting_or_global( 'retentionDays', 'retention_days' );
	}

	/**
	 * Suggested text for the site's privacy policy.
	 *
	 * @return void
	 */
	public static function add_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html__( 'When you submit a form on this site, we store your answers, the page you sent them from and the date. Depending on the site settings we may also store a one-way hash of your IP address and your browser’s user agent, used only to prevent spam.', 'formline' ) . '</p>';
		if ( (int) Settings::get( 'retention_days' ) > 0 ) {
			/* translators: %d: number of days. */
			$text .= '<p>' . esc_html( sprintf( __( 'Form entries are deleted automatically after %d days.', 'formline' ), (int) Settings::get( 'retention_days' ) ) ) . '</p>';
		}
		wp_add_privacy_policy_content( __( 'Formline', 'formline' ), wp_kses_post( $text ) );
	}
}
