<?php
/**
 * The `formline_form` custom post type.
 *
 * @package Formline
 */

namespace Formline\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the form post type. The schema lives in post_content as JSON.
 */
final class PostType {

	/**
	 * Post type slug.
	 */
	const NAME = 'formline_form';

	/**
	 * Registers the post type.
	 *
	 * @return void
	 */
	public static function register() {
		register_post_type(
			self::NAME,
			array(
				'labels'              => array(
					'name'          => __( 'Forms', 'formline' ),
					'singular_name' => __( 'Form', 'formline' ),
				),
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title', 'revisions' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}
}
