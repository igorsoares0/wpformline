<?php
/**
 * Base for Pro tests: turns the plan on and loads the Pro modules for each test.
 *
 * @package Formline
 */

namespace Formline\Tests\Pro;

use Formline\Plan;
use Formline\Plugin;
use Formline\Pro\Pro;
use Formline\Style\Style;
use Formline\Tests\TestCase;

/**
 * Pro test case.
 */
abstract class ProTestCase extends TestCase {

	public function set_up() {
		parent::set_up();
		Plan::set_override( true );
		Pro::load_modules(); // Hooks are restored by the WP test suite after each test.
		Plugin::instance()->reset_fields();
		Style::reset();
		// Rebuild the REST server so routes added by Pro modules (e.g. file downloads) exist.
		$GLOBALS['wp_rest_server'] = null;
	}

	public function tear_down() {
		$GLOBALS['wp_rest_server'] = null;
		Plan::set_override( null );
		Plugin::instance()->reset_fields();
		parent::tear_down();
	}
}
