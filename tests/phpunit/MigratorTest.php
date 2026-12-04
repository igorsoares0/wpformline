<?php
/**
 * Migrator tests.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Schema\Migrator;

/**
 * @covers \Formline\Schema\Migrator
 */
class MigratorTest extends TestCase {

	public function test_current_version_passes_through() {
		$schema = $this->contact_schema();
		$this->assertSame( $schema, Migrator::migrate( $schema ) );
	}

	public function test_missing_version_is_treated_as_v1() {
		$migrated = Migrator::migrate( array( 'fields' => array() ) );
		$this->assertSame( 1, $migrated['version'] );
	}
}
