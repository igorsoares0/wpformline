<?php
/**
 * Which plan the site is on.
 *
 * @package Formline
 */

namespace Formline;

defined( 'ABSPATH' ) || exit;

/**
 * Pro features run only when the Pro code is present (it is removed from the wordpress.org build)
 * and the site has a license. In development, FORMLINE_DEV_PRO unlocks it without a license.
 */
final class Plan {

	/**
	 * Test override: null = real check.
	 *
	 * @var bool|null
	 */
	private static $override = null;

	/**
	 * Whether Pro features are available.
	 *
	 * @return bool
	 */
	public static function is_pro() {
		if ( null !== self::$override ) {
			return self::$override;
		}
		if ( ! defined( 'FORMLINE_PRO_LOADED' ) ) {
			return false;
		}
		if ( defined( 'FORMLINE_DEV_PRO' ) && FORMLINE_DEV_PRO ) {
			return true;
		}
		$fs = formline_fs();
		return $fs && $fs->can_use_premium_code();
	}

	/**
	 * Where the "Upgrade" buttons go.
	 *
	 * @return string
	 */
	public static function upgrade_url() {
		$fs = formline_fs();
		if ( $fs ) {
			return $fs->get_upgrade_url();
		}
		/**
		 * Filters the upgrade URL used before Freemius is configured.
		 *
		 * @param string $url URL.
		 */
		return (string) apply_filters( 'formline_upgrade_url', 'https://formline.app/pricing/' );
	}

	/**
	 * Forces the plan in tests. Pass null to restore the real check.
	 *
	 * @param bool|null $is_pro Plan.
	 * @return void
	 */
	public static function set_override( $is_pro ) {
		self::$override = $is_pro;
	}
}
