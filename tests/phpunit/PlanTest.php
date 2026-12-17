<?php
/**
 * Plan gate.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Plan;

/**
 * @covers \Formline\Plan
 */
class PlanTest extends TestCase {

	public function test_dev_switch_only_works_on_local_and_development_sites() {
		$this->assertTrue( Plan::dev_unlocked( 'local', true ) );
		$this->assertTrue( Plan::dev_unlocked( 'development', true ) );
		$this->assertFalse( Plan::dev_unlocked( 'staging', true ) );
		$this->assertFalse( Plan::dev_unlocked( 'production', true ), 'Production sites ignore the switch' );
		$this->assertFalse( Plan::dev_unlocked( 'local', false ) );
	}
}
