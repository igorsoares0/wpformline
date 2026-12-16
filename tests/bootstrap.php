<?php
/**
 * PHPUnit bootstrap for WordPress integration tests (runs inside wp-env's tests-cli container).
 *
 * @package Formline
 */

$formline_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $formline_tests_dir ) {
	$formline_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $formline_tests_dir . '/includes/functions.php' ) ) {
	echo "Could not find {$formline_tests_dir}/includes/functions.php. Run the tests through `npm run test:php`." . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// Polyfills required by the WP test suite.
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );

// Licensing (Freemius) stays off in tests; Plan::set_override() picks the plan.
define( 'FORMLINE_FS_DISABLED', true );

require_once $formline_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/formline.php';

		// Each test already runs inside a transaction; MySQL can't nest them.
		add_filter( 'formline_use_db_transactions', '__return_false' );
		// Send notifications inline so tests can assert on them.
		add_filter( 'formline_send_notifications_async', '__return_false' );
	}
);

require $formline_tests_dir . '/includes/bootstrap.php';

// Create tables and capabilities as plugin activation would.
\Formline\Install\Installer::install();

require_once __DIR__ . '/phpunit/TestCase.php';
require_once __DIR__ . '/phpunit/Pro/ProTestCase.php';
