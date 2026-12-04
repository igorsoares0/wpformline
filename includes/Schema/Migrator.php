<?php
/**
 * Upgrades stored schemas to the current version on read.
 *
 * @package Formline
 */

namespace Formline\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Each step takes a schema at version N and returns it at N + 1.
 */
final class Migrator {

	/**
	 * Current schema version.
	 */
	const CURRENT_VERSION = 1;

	/**
	 * Migrates a decoded schema to CURRENT_VERSION.
	 *
	 * @param array<string, mixed> $schema Decoded schema.
	 * @return array<string, mixed>
	 */
	public static function migrate( array $schema ) {
		$version = isset( $schema['version'] ) ? (int) $schema['version'] : 1;
		if ( $version < 1 ) {
			$version = 1;
		}

		while ( $version < self::CURRENT_VERSION ) {
			$step = 'to_' . ( $version + 1 );
			if ( ! method_exists( __CLASS__, $step ) ) {
				break;
			}
			$schema = self::$step( $schema );
			++$version;
		}

		$schema['version'] = $version;
		return $schema;
	}

	/*
	 * Future migrations go here, e.g.:
	 *
	 * private static function to_2( array $schema ) { …; return $schema; }
	 */
}
