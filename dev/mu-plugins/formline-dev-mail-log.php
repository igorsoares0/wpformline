<?php
/**
 * Development only (mapped by .wp-env.json): instead of sending, append every email to
 * wp-content/formline-mail.log so notifications can be checked locally.
 *
 * @package Formline
 */

add_filter(
	'pre_wp_mail',
	static function ( $short_circuit, $atts ) {
		$line = wp_json_encode(
			array(
				'time'    => gmdate( 'c' ),
				'to'      => $atts['to'],
				'subject' => $atts['subject'],
				'headers' => $atts['headers'],
				'message' => $atts['message'],
			)
		);
		file_put_contents( WP_CONTENT_DIR . '/formline-mail.log', $line . "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return true;
	},
	10,
	2
);
