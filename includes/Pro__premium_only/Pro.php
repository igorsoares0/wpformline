<?php
/**
 * Formline Pro bootstrap. This folder is removed from the free (wordpress.org) build.
 *
 * Pro is built only on the plugin's public hooks: anything it does, a third-party extension could do.
 *
 * @package Formline
 */

namespace Formline\Pro;

defined( 'ABSPATH' ) || exit;

/**
 * Registers Pro modules.
 */
final class Pro {

	/**
	 * Boots Pro. Modules check Plan::is_pro() themselves, so an unlicensed site behaves like the free plugin.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( ! defined( 'FORMLINE_PRO_LOADED' ) ) {
			define( 'FORMLINE_PRO_LOADED', true );
		}
		add_action( 'plugins_loaded', array( __CLASS__, 'load_modules' ), 5 );
	}

	/**
	 * Loads modules once the plan is known.
	 *
	 * @return void
	 */
	public static function load_modules() {
		if ( ! \Formline\Plan::is_pro() ) {
			return;
		}
		foreach ( self::modules() as $module ) {
			$module::register();
		}
	}

	/**
	 * Module classes, each with a static register().
	 *
	 * @return string[]
	 */
	public static function modules() {
		return array(
			Conditions::class,
			Notifications::class,
			MultiStep::class,
			Uploads::class,
			VisualFields::class,
			Styling::class,
			Calculations::class,
			ProSettings::class,
			EntryMeta::class,
			Integrations::class,
			Payments::class,
			Conversational::class,
			Fonts::class,
		);
	}
}
