<?php
/**
 * Plugin Name:       Formline
 * Description:       Lightweight, cache-friendly forms with a drag-and-drop builder.
 * Version:           0.1.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            formline
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       formline
 * Domain Path:       /languages
 *
 * @package Formline
 */

defined( 'ABSPATH' ) || exit;

define( 'FORMLINE_VERSION', '0.1.0' );
define( 'FORMLINE_PLUGIN_FILE', __FILE__ );
define( 'FORMLINE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FORMLINE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'FORMLINE_MIN_PHP', '7.4' );
define( 'FORMLINE_MIN_WP', '6.3' );

/**
 * Whether the server meets the plugin's minimum requirements.
 *
 * @return bool
 */
function formline_requirements_met() {
	global $wp_version;
	return version_compare( PHP_VERSION, FORMLINE_MIN_PHP, '>=' ) && version_compare( $wp_version, FORMLINE_MIN_WP, '>=' );
}

if ( ! formline_requirements_met() ) {
	add_action(
		'admin_notices',
		static function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: minimum PHP version, 2: minimum WordPress version. */
						__( 'Formline requires PHP %1$s+ and WordPress %2$s+. The plugin is inactive.', 'formline' ),
						FORMLINE_MIN_PHP,
						FORMLINE_MIN_WP
					)
				)
			);
		}
	);
	return;
}

if ( file_exists( FORMLINE_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once FORMLINE_PLUGIN_DIR . 'vendor/autoload.php';
} else {
	// Fallback PSR-4 autoloader so the plugin runs without `composer install` (e.g. the wp.org build).
	spl_autoload_register(
		static function ( $class_name ) {
			if ( 0 !== strpos( $class_name, 'Formline\\' ) ) {
				return;
			}
			$relative = substr( $class_name, strlen( 'Formline\\' ) );
			// Pro classes live in a folder the free build doesn't ship.
			if ( 0 === strpos( $relative, 'Pro\\' ) ) {
				$relative = 'Pro__premium_only\\' . substr( $relative, 4 );
			}
			$file = FORMLINE_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

require_once FORMLINE_PLUGIN_DIR . 'includes/freemius.php';

// Pro features. The folder is removed from the free build by the Freemius deployment.
if ( file_exists( FORMLINE_PLUGIN_DIR . 'includes/Pro__premium_only/Pro.php' ) ) {
	\Formline\Pro\Pro::boot();
}

register_activation_hook( __FILE__, array( \Formline\Install\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Formline\Install\Installer::class, 'deactivate' ) );

\Formline\Plugin::instance()->boot();
