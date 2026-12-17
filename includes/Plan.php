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
 * and the site has a license. On a local or development site, FORMLINE_DEV_PRO unlocks it
 * without a license (it has no effect on production sites).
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
		if ( self::dev_unlocked() ) {
			return true;
		}
		$fs = formline_fs();
		return $fs && $fs->can_use_premium_code();
	}

	/**
	 * Whether the development switch unlocks Pro: FORMLINE_DEV_PRO on a site whose environment
	 * type is "local" or "development" (wp-env, LocalWP…). Production sites ignore it.
	 *
	 * @param string|null $environment Environment type; defaults to wp_get_environment_type().
	 * @param bool|null   $dev_switch  Switch value; defaults to the FORMLINE_DEV_PRO constant.
	 * @return bool
	 */
	public static function dev_unlocked( $environment = null, $dev_switch = null ) {
		$environment = null === $environment ? wp_get_environment_type() : $environment;
		$dev_switch  = null === $dev_switch ? defined( 'FORMLINE_DEV_PRO' ) && FORMLINE_DEV_PRO : $dev_switch;
		return $dev_switch && in_array( $environment, array( 'local', 'development' ), true );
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
