<?php
/**
 * Freemius SDK bootstrap (licensing, upgrades, opt-in).
 *
 * The product ID and public key are public (they ship in every copy of the plugin) and can be
 * overridden per environment with constants. The SDK is not started when:
 * - FORMLINE_DEV_PRO is on, on a local or development site (Pro without a license), or
 * - FORMLINE_FS_DISABLED is on (automated tests).
 * The secret key never ships: for sandbox purchases on a local site only, set
 * FORMLINE_FS_SECRET_KEY in that site's wp-config.php.
 *
 * @package Formline
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'FORMLINE_FS_ID' ) ) {
	define( 'FORMLINE_FS_ID', '49271' ); // Freemius product ID.
}
if ( ! defined( 'FORMLINE_FS_PUBLIC_KEY' ) ) {
	define( 'FORMLINE_FS_PUBLIC_KEY', 'pk_ee248b8666a5aba58a6fb4530890f' ); // Public key. Never the secret key.
}

/**
 * Freemius instance, or null when the product isn't configured yet.
 *
 * @return Freemius|null
 */
function formline_fs() {
	global $formline_fs;

	if ( ! isset( $formline_fs ) ) {
		$skip = '' === FORMLINE_FS_ID
			|| '' === FORMLINE_FS_PUBLIC_KEY
			|| \Formline\Plan::dev_unlocked()
			|| ( defined( 'FORMLINE_FS_DISABLED' ) && FORMLINE_FS_DISABLED );
		if ( $skip ) {
			$formline_fs = false;
		} else {
			require_once FORMLINE_PLUGIN_DIR . 'freemius/start.php';
			if ( defined( 'FORMLINE_FS_SECRET_KEY' ) && '' !== FORMLINE_FS_SECRET_KEY && ! defined( 'WP_FS__formline_SECRET_KEY' ) ) {
				// Local sandbox testing only; the key lives in that site's wp-config.php. The SDK reads it
				// from this constant, so it never sits in the arguments below.
				define( 'WP_FS__formline_SECRET_KEY', FORMLINE_FS_SECRET_KEY ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound, Generic.NamingConventions.UpperCaseConstantName.ConstantNotUpperCase -- name set by the SDK.
			}
			// Arguments inline on purpose: Freemius' deployment rewrites `is_premium` here for the free build.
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

if ( formline_fs() ) {
	// Freemius owns the uninstall hook (it reports the uninstall), so the cleanup runs after it.
	formline_fs()->add_action( 'after_uninstall', array( \Formline\Install\Uninstaller::class, 'run' ) );
} else {
	// SDK off (local development): WordPress calls the cleanup directly.
	register_uninstall_hook( FORMLINE_PLUGIN_FILE, array( \Formline\Install\Uninstaller::class, 'run' ) );
}

/**
 * Fires once Freemius is set up (or skipped).
 */
do_action( 'formline_fs_loaded' );
