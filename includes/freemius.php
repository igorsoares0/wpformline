<?php
/**
 * Freemius SDK bootstrap (licensing, upgrades, opt-in).
 *
 * The product ID and public key come from constants so they can be set per environment.
 * Until they exist (no Freemius product yet) the SDK is not started at all.
 *
 * @package Formline
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'FORMLINE_FS_ID' ) ) {
	define( 'FORMLINE_FS_ID', '' ); // Freemius product ID, e.g. '12345'.
}
if ( ! defined( 'FORMLINE_FS_PUBLIC_KEY' ) ) {
	define( 'FORMLINE_FS_PUBLIC_KEY', '' ); // Freemius public key, e.g. 'pk_…'. Never the secret key.
}

/**
 * Freemius instance, or null when the product isn't configured yet.
 *
 * @return Freemius|null
 */
function formline_fs() {
	global $formline_fs;

	if ( ! isset( $formline_fs ) ) {
		if ( '' === FORMLINE_FS_ID || '' === FORMLINE_FS_PUBLIC_KEY ) {
			$formline_fs = false;
		} else {
			require_once FORMLINE_PLUGIN_DIR . 'freemius/start.php';
			$formline_fs = fs_dynamic_init(
				array(
					'id'                  => FORMLINE_FS_ID,
					'slug'                => 'formline',
					'premium_slug'        => 'formline-pro',
					'type'                => 'plugin',
					'public_key'          => FORMLINE_FS_PUBLIC_KEY,
					'is_premium'          => true,
					'premium_suffix'      => 'Pro',
					'has_premium_version' => true,
					'has_addons'          => false,
					'has_paid_plans'      => true,
					'menu'                => array(
						'slug'    => 'formline-forms',
						'contact' => false,
						'support' => false,
					),
				)
			);
		}
	}

	return $formline_fs ? $formline_fs : null;
}

formline_fs();

/**
 * Fires once Freemius is set up (or skipped).
 */
do_action( 'formline_fs_loaded' );
