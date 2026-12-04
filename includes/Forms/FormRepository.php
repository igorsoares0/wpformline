<?php
/**
 * CRUD for forms (the `formline_form` post type).
 *
 * @package Formline
 */

namespace Formline\Forms;

use Formline\Install\Installer;
use Formline\Schema\Migrator;
use Formline\Schema\Sanitizer;
use Formline\Schema\Schema;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Shared by the REST controller and WP-CLI so both apply the same sanitization.
 */
final class FormRepository {

	/**
	 * Allowed statuses: `publish` = active, `draft` = inactive.
	 */
	const STATUSES = array( 'publish', 'draft' );

	/**
	 * Lists forms.
	 *
	 * @param array<string, mixed> $args `status`, `search`, `page`, `per_page`.
	 * @return array{items: array<int, array<string, mixed>>, total: int, pages: int}
	 */
	public function query( array $args = array() ) {
		$status = isset( $args['status'] ) && in_array( $args['status'], self::STATUSES, true ) ? $args['status'] : self::STATUSES;

		$query = new \WP_Query(
			array(
				'post_type'      => PostType::NAME,
				'post_status'    => $status,
				's'              => isset( $args['search'] ) ? (string) $args['search'] : '',
				'paged'          => isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1,
				'posts_per_page' => isset( $args['per_page'] ) ? min( 100, max( 1, (int) $args['per_page'] ) ) : 20,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => false,
			)
		);

		$items   = array_map( array( $this, 'summary' ), $query->posts );
		$entries = self::entry_counts( wp_list_pluck( $items, 'id' ) );
		foreach ( $items as &$item ) {
			$item['entries'] = isset( $entries[ $item['id'] ] ) ? $entries[ $item['id'] ] : 0;
		}
		unset( $item );

		return array(
			'items' => $items,
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
		);
	}

	/**
	 * Gets a form with its schema.
	 *
	 * @param int $id Form ID.
	 * @return array<string, mixed>|null
	 */
	public function get( $id ) {
		$post = $this->post( $id );
		if ( ! $post ) {
			return null;
		}
		$data           = $this->summary( $post );
		$data['schema'] = Migrator::migrate( Schema::decode( $post->post_content ) );
		return $data;
	}

	/**
	 * Creates a form.
	 *
	 * @param string $title  Title.
	 * @param mixed  $schema Raw schema (decoded JSON).
	 * @param string $status `publish` or `draft`.
	 * @return int|WP_Error Form ID.
	 */
	public function create( $title, $schema, $status = 'draft' ) {
		$clean = ( new Sanitizer() )->sanitize( null === $schema ? array() : $schema );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => PostType::NAME,
					'post_title'   => sanitize_text_field( (string) $title ),
					'post_status'  => in_array( $status, self::STATUSES, true ) ? $status : 'draft',
					'post_content' => self::encode( $clean ),
				)
			),
			true
		);

		return is_wp_error( $id ) ? $id : (int) $id;
	}

	/**
	 * Updates a form. Only the given keys change.
	 *
	 * @param int                  $id      Form ID.
	 * @param array<string, mixed> $changes `title`, `schema`, `status`.
	 * @return int|WP_Error Form ID.
	 */
	public function update( $id, array $changes ) {
		$post = $this->post( $id );
		if ( ! $post ) {
			return self::not_found();
		}

		$data = array( 'ID' => $post->ID );

		if ( array_key_exists( 'schema', $changes ) ) {
			$clean = ( new Sanitizer() )->sanitize( $changes['schema'] );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			$data['post_content'] = self::encode( $clean );
		}
		if ( isset( $changes['title'] ) ) {
			$data['post_title'] = sanitize_text_field( (string) $changes['title'] );
		}
		if ( isset( $changes['status'] ) ) {
			if ( ! in_array( $changes['status'], self::STATUSES, true ) ) {
				return new WP_Error( 'formline_invalid_status', __( 'Status must be "publish" or "draft".', 'formline' ), array( 'status' => 400 ) );
			}
			$data['post_status'] = $changes['status'];
		}

		$result = wp_update_post( wp_slash( $data ), true );
		return is_wp_error( $result ) ? $result : (int) $post->ID;
	}

	/**
	 * Deletes a form: moves it to the trash, or removes it for good with $force.
	 * Entries are kept either way.
	 *
	 * @param int  $id    Form ID.
	 * @param bool $force Skip the trash.
	 * @return true|WP_Error
	 */
	public function delete( $id, $force = false ) {
		$post = $this->post( $id, true );
		if ( ! $post ) {
			return self::not_found();
		}
		$result = $force ? wp_delete_post( $post->ID, true ) : wp_trash_post( $post->ID );
		return $result ? true : new WP_Error( 'formline_delete_failed', __( 'The form could not be deleted.', 'formline' ), array( 'status' => 500 ) );
	}

	/**
	 * Duplicates a form as an inactive copy.
	 *
	 * @param int $id Form ID.
	 * @return int|WP_Error New form ID.
	 */
	public function duplicate( $id ) {
		$form = $this->get( $id );
		if ( ! $form ) {
			return self::not_found();
		}
		/* translators: %s: original form title. */
		$title = sprintf( __( '%s (copy)', 'formline' ), $form['title'] );
		return $this->create( $title, $form['schema'], 'draft' );
	}

	/**
	 * Form summary (no schema).
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	public function summary( WP_Post $post ) {
		$schema = Schema::decode( $post->post_content );
		return array(
			'id'         => (int) $post->ID,
			'title'      => $post->post_title,
			'status'     => $post->post_status,
			'fieldCount' => isset( $schema['fields'] ) && is_array( $schema['fields'] ) ? count( $schema['fields'] ) : 0,
			'slug'       => $post->post_name,
			'pageUrl'    => FormPage::url( $post ),
			'previewUrl' => FormPage::preview_url( $post->ID ),
			'created'    => self::rfc3339( $post->post_date_gmt, $post->post_date ),
			'modified'   => self::rfc3339( $post->post_modified_gmt, $post->post_modified ),
		);
	}

	/**
	 * RFC 3339 date from a GMT column, falling back to the local one. New drafts store
	 * `0000-00-00 00:00:00` in the GMT columns ("floating" dates).
	 *
	 * @param string $gmt   GMT MySQL date.
	 * @param string $local Local MySQL date.
	 * @return string
	 */
	private static function rfc3339( $gmt, $local ) {
		if ( '' === (string) $gmt || 0 === strpos( (string) $gmt, '0000-00-00' ) ) {
			$gmt = get_gmt_from_date( $local );
		}
		return mysql_to_rfc3339( $gmt );
	}

	/**
	 * Non-spam, non-trashed entry counts per form.
	 *
	 * @param int[] $form_ids Form IDs.
	 * @return array<int, int>
	 */
	private static function entry_counts( array $form_ids ) {
		global $wpdb;
		$form_ids = array_filter( array_map( 'intval', $form_ids ) );
		if ( ! $form_ids ) {
			return array();
		}
		$table        = Installer::entries_table();
		$placeholders = implode( ',', array_fill( 0, count( $form_ids ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name is internal; placeholders built above.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT form_id, COUNT(*) AS total FROM %i WHERE form_id IN ({$placeholders}) AND status IN ('new','read') GROUP BY form_id", array_merge( array( $table ), $form_ids ) ),
			ARRAY_A
		);
		// phpcs:enable
		$counts = array();
		foreach ( $rows as $row ) {
			$counts[ (int) $row['form_id'] ] = (int) $row['total'];
		}
		return $counts;
	}

	/**
	 * Loads a form post.
	 *
	 * @param int  $id            Form ID.
	 * @param bool $include_trash Also return trashed forms.
	 * @return WP_Post|null
	 */
	private function post( $id, $include_trash = false ) {
		$post = get_post( (int) $id );
		if ( ! $post || PostType::NAME !== $post->post_type ) {
			return null;
		}
		if ( ! $include_trash && 'trash' === $post->post_status ) {
			return null;
		}
		return $post;
	}

	/**
	 * Encodes a schema for post_content. `<`, `>`, `&` and quotes are hex-escaped so
	 * kses filters on post_content cannot alter the JSON.
	 *
	 * @param array<string, mixed> $schema Schema.
	 * @return string
	 */
	private static function encode( array $schema ) {
		return (string) wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	}

	/**
	 * Not-found error.
	 *
	 * @return WP_Error
	 */
	private static function not_found() {
		return new WP_Error( 'formline_form_not_found', __( 'Form not found.', 'formline' ), array( 'status' => 404 ) );
	}
}
